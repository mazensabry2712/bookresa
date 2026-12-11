<?php

declare(strict_types=1);

use App\Domain\Billing\Enums\WorkspaceFeatureBillingAccountStatus;
use App\Domain\Billing\Enums\WorkspaceFeatureSelectionStatus;
use App\Domain\Billing\Models\WorkspaceFeatureBillingAccount;
use App\Domain\Billing\Models\WorkspaceFeatureInvoice;
use App\Domain\Billing\Models\WorkspaceFeatureSelection;
use App\Domain\Billing\Services\GenerateWorkspaceFeatureInvoice;
use App\Domain\Booking\Actions\CreateBooking;
use App\Domain\Booking\Models\Booking;
use App\Domain\Booking\Models\BookingNotificationDelivery;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Module\Enums\ModulePricingMode;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\ModulePrice;
use App\Domain\Scheduling\Actions\SetBusinessWorkingHours;
use App\Domain\Scheduling\Enums\DayOfWeek;
use App\Domain\Service\Actions\CreateService;
use App\Domain\Service\Models\Service;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Jobs\DeliverBookingNotification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

$projectRoot = dirname(__DIR__, 2);

require $projectRoot.'/vendor/autoload.php';

/**
 * Apply only the explicitly configured disposable MariaDB connection.
 *
 * @return array<string, string>
 */
function mariadbConcurrencyEnvironment(): array
{
    if (getenv('BOOKRESA_TEST_DB_DRIVER') !== 'mariadb') {
        throw new RuntimeException('Concurrency tests require BOOKRESA_TEST_DB_DRIVER=mariadb.');
    }

    $host = trim((string) getenv('BOOKRESA_MARIADB_TEST_HOST'));
    $port = trim((string) (getenv('BOOKRESA_MARIADB_TEST_PORT') ?: '3307'));
    $database = trim((string) getenv('BOOKRESA_MARIADB_TEST_DATABASE'));
    $username = trim((string) getenv('BOOKRESA_MARIADB_TEST_USERNAME'));
    $password = (string) (getenv('BOOKRESA_MARIADB_TEST_PASSWORD') ?: '');

    if (!in_array($host, ['127.0.0.1', '::1'], true)) {
        throw new RuntimeException('Concurrency tests are restricted to loopback MariaDB hosts.');
    }

    if (preg_match('/\Abookresa_test_[a-z0-9_]+\z/i', $database) !== 1
        || preg_match('/\Abookresa_test_[a-z0-9_]+\z/i', $username) !== 1) {
        throw new RuntimeException('Concurrency tests require a dedicated bookresa_test_* database and user.');
    }

    if (!ctype_digit($port) || (int) $port < 1 || (int) $port > 65535 || $password === '') {
        throw new RuntimeException('A valid local MariaDB port and non-empty disposable test password are required.');
    }

    $environment = [
        'APP_ENV' => 'testing',
        'APP_DEBUG' => 'false',
        'DB_CONNECTION' => 'mariadb',
        'DB_HOST' => $host,
        'DB_PORT' => $port,
        'DB_DATABASE' => $database,
        'DB_USERNAME' => $username,
        'DB_PASSWORD' => $password,
        'DB_CHARSET' => 'utf8mb4',
        'DB_COLLATION' => 'utf8mb4_unicode_ci',
        'DB_URL' => '',
        'DB_SOCKET' => '',
        'CACHE_STORE' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'database',
        'MAIL_MAILER' => 'array',
        'BROADCAST_CONNECTION' => 'null',
        'PULSE_ENABLED' => 'false',
        'TELESCOPE_ENABLED' => 'false',
        'NIGHTWATCH_ENABLED' => 'false',
    ];

    foreach ($environment as $name => $value) {
        putenv($name.'='.$value);
        $_ENV[$name] = $value;
        $_SERVER[$name] = $value;
    }

    return $environment;
}

/**
 * Boot Laravel in either the parent or a worker process.
 */
function bootConcurrencyApplication(string $projectRoot): void
{
    $app = require $projectRoot.'/bootstrap/app.php';
    $app->make(Kernel::class)->bootstrap();
}

/**
 * Wait for a parent/worker synchronization marker.
 */
function waitForConcurrencyMarker(string $path, int $timeoutSeconds = 30): void
{
    $deadline = microtime(true) + $timeoutSeconds;

    while (!is_file($path)) {
        if (microtime(true) >= $deadline) {
            throw new RuntimeException('Timed out waiting for a concurrency synchronization marker.');
        }

        usleep(10_000);
    }
}

/**
 * Emit a machine-readable result without printing credentials or database URLs.
 *
 * @param  array<string, mixed>  $result
 */
function emitConcurrencyResult(array $result): void
{
    fwrite(STDOUT, 'BOOKRESA_CONCURRENCY_RESULT:'.json_encode($result, JSON_THROW_ON_ERROR).PHP_EOL);
}

/**
 * Execute one worker after the parent releases its barrier.
 *
 * @param  array<string, mixed>  $payload
 */
function runConcurrencyWorker(
    string $projectRoot,
    string $mode,
    array $payload,
    string $readyPath,
    string $startBarrier,
    string $secondBarrier,
    string $firstLockPath,
): never {
    try {
        mariadbConcurrencyEnvironment();
        bootConcurrencyApplication($projectRoot);

        file_put_contents($readyPath, 'ready', LOCK_EX);
        waitForConcurrencyMarker($startBarrier);

        if ($mode === 'booking') {
            Notification::fake();

            $tenant = Tenant::query()->findOrFail((int) $payload['tenant_id']);
            app(CurrentTenant::class)->set($tenant);

            $service = Service::query()->findOrFail((int) $payload['service_id']);

            try {
                $booking = app(CreateBooking::class)->handle(
                    $service,
                    (string) $payload['customer_name'],
                    (string) $payload['phone'],
                    null,
                    CarbonImmutable::parse((string) $payload['starts_at']),
                    null,
                    null,
                    null,
                    'cash',
                );

                emitConcurrencyResult([
                    'result' => 'created',
                    'booking_id' => (int) $booking->getKey(),
                ]);
            } catch (RuntimeException $exception) {
                $expectedRejection = __('app.booking_ui.selected_time_unavailable');

                if ($exception->getMessage() !== $expectedRejection) {
                    throw $exception;
                }

                emitConcurrencyResult([
                    'result' => 'rejected',
                    'reason' => $exception->getMessage(),
                ]);
            }

            exit(0);
        }

        if ($mode === 'invoice') {
            $account = WorkspaceFeatureBillingAccount::withoutGlobalScopes()
                ->findOrFail((int) $payload['billing_account_id']);

            $invoice = app(GenerateWorkspaceFeatureInvoice::class)->handle(
                $account,
                CarbonImmutable::now('UTC'),
            );

            if (!$invoice instanceof WorkspaceFeatureInvoice) {
                throw new RuntimeException('A concurrent invoice worker returned no invoice.');
            }

            emitConcurrencyResult([
                'result' => 'issued',
                'invoice_id' => (int) $invoice->getKey(),
            ]);

            exit(0);
        }

        if ($mode === 'outbox') {
            $exitCode = Artisan::call('bookresa:dispatch-booking-notification-outbox', [
                '--limit' => 20,
            ]);

            if ($exitCode !== 0) {
                throw new RuntimeException('The booking notification outbox dispatcher returned a failure exit code.');
            }

            emitConcurrencyResult([
                'result' => 'dispatched',
                'exit_code' => $exitCode,
            ]);

            exit(0);
        }

        if ($mode === 'deadlock') {
            $attempts = 0;
            $table = (string) $payload['table'];
            $firstId = (int) $payload['first_id'];
            $secondId = (int) $payload['second_id'];

            if (preg_match('/\Abookresa_deadlock_[a-f0-9]{12}\z/', $table) !== 1) {
                throw new RuntimeException('Invalid temporary deadlock probe table name.');
            }

            DB::transaction(function () use (
                &$attempts,
                $table,
                $firstId,
                $secondId,
                $firstLockPath,
                $secondBarrier,
            ): void {
                $attempts++;

                $first = DB::table($table)
                    ->where('id', $firstId)
                    ->lockForUpdate()
                    ->first();

                if ($first === null) {
                    throw new RuntimeException('The first deadlock probe row is missing.');
                }

                file_put_contents($firstLockPath, 'locked', LOCK_EX);
                waitForConcurrencyMarker($secondBarrier);

                $second = DB::table($table)
                    ->where('id', $secondId)
                    ->lockForUpdate()
                    ->first();

                if ($second === null) {
                    throw new RuntimeException('The second deadlock probe row is missing.');
                }

                DB::table($table)->whereIn('id', [1, 2])->increment('hits');
            }, 3);

            emitConcurrencyResult([
                'result' => 'committed',
                'transaction_callback_attempts' => $attempts,
            ]);

            exit(0);
        }

        throw new RuntimeException('Unknown concurrency worker mode.');
    } catch (Throwable $exception) {
        fwrite(STDERR, get_class($exception).': '.$exception->getMessage().PHP_EOL);
        emitConcurrencyResult([
            'result' => 'error',
            'exception' => get_class($exception),
            'message' => $exception->getMessage(),
        ]);

        exit(1);
    }
}

/**
 * Start multiple independent PHP processes and release them together.
 *
 * @param  array<int, array<string, mixed>>  $payloads
 * @param  array<string, string>  $workerEnvironment
 * @return array<int, array<string, mixed>>
 */
function runConcurrentWorkers(
    string $projectRoot,
    string $mode,
    array $payloads,
    array $workerEnvironment,
    bool $waitForFirstLocks = false,
): array {
    $directory = storage_path('framework/testing/mariadb-concurrency-'.bin2hex(random_bytes(8)));

    if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the temporary concurrency-test directory.');
    }

    $startBarrier = $directory.'/start';
    $secondBarrier = $directory.'/second';
    $workers = [];

    try {
        foreach ($payloads as $index => $payload) {
            $readyPath = $directory.'/ready-'.$index;
            $firstLockPath = $directory.'/first-lock-'.$index;
            $encodedPayload = base64_encode(json_encode($payload, JSON_THROW_ON_ERROR));

            $process = new Process(
                [
                    PHP_BINARY,
                    __FILE__,
                    '--worker',
                    $mode,
                    $encodedPayload,
                    $readyPath,
                    $startBarrier,
                    $secondBarrier,
                    $firstLockPath,
                ],
                $projectRoot,
                $workerEnvironment,
                null,
                120,
            );

            $process->start();

            $workers[] = [
                'process' => $process,
                'ready' => $readyPath,
                'first_lock' => $firstLockPath,
            ];
        }

        $readyPaths = array_column($workers, 'ready');
        $readyDeadline = microtime(true) + 40;

        while (count(array_filter($readyPaths, 'is_file')) !== count($readyPaths)) {
            foreach ($workers as $worker) {
                /** @var Process $process */
                $process = $worker['process'];

                if (!$process->isRunning() && !is_file($worker['ready'])) {
                    throw new RuntimeException(
                        'A concurrency worker exited before becoming ready: '.$process->getErrorOutput().$process->getOutput(),
                    );
                }
            }

            if (microtime(true) >= $readyDeadline) {
                throw new RuntimeException('Concurrency workers did not reach the start barrier in time.');
            }

            usleep(20_000);
        }

        touch($startBarrier);

        if ($waitForFirstLocks) {
            $lockPaths = array_column($workers, 'first_lock');
            $lockDeadline = microtime(true) + 40;

            while (count(array_filter($lockPaths, 'is_file')) !== count($lockPaths)) {
                foreach ($workers as $worker) {
                    /** @var Process $process */
                    $process = $worker['process'];

                    if (!$process->isRunning() && !is_file($worker['first_lock'])) {
                        throw new RuntimeException(
                            'A deadlock worker exited before acquiring its first row lock: '.$process->getErrorOutput().$process->getOutput(),
                        );
                    }
                }

                if (microtime(true) >= $lockDeadline) {
                    throw new RuntimeException('Deadlock workers did not acquire their first row locks in time.');
                }

                usleep(10_000);
            }

            touch($secondBarrier);
        }

        $results = [];

        foreach ($workers as $worker) {
            /** @var Process $process */
            $process = $worker['process'];
            $process->wait();

            if (!$process->isSuccessful()) {
                throw new RuntimeException(
                    'Concurrency worker failed: '.$process->getErrorOutput().$process->getOutput(),
                );
            }

            $resultLine = null;

            foreach (preg_split('/\R/', trim($process->getOutput())) ?: [] as $line) {
                if (str_starts_with($line, 'BOOKRESA_CONCURRENCY_RESULT:')) {
                    $resultLine = substr($line, strlen('BOOKRESA_CONCURRENCY_RESULT:'));
                }
            }

            if ($resultLine === null) {
                throw new RuntimeException('A concurrency worker did not emit its structured result.');
            }

            $result = json_decode($resultLine, true, 512, JSON_THROW_ON_ERROR);

            if (!is_array($result) || ($result['result'] ?? null) === 'error') {
                throw new RuntimeException('A concurrency worker returned an invalid result.');
            }

            $results[] = $result;
        }

        return $results;
    } finally {
        touch($startBarrier);
        touch($secondBarrier);

        foreach ($workers as $worker) {
            /** @var Process $process */
            $process = $worker['process'];

            if ($process->isRunning()) {
                $process->stop(1);
            }
        }

        foreach (glob($directory.'/*') ?: [] as $path) {
            if (is_file($path)) {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}

/*
|--------------------------------------------------------------------------
| Worker entry point
|--------------------------------------------------------------------------
*/

if (($argv[1] ?? null) === '--worker') {
    $mode = (string) ($argv[2] ?? '');
    $payload = json_decode(base64_decode((string) ($argv[3] ?? ''), true) ?: '', true, 512, JSON_THROW_ON_ERROR);

    if (!is_array($payload)) {
        fwrite(STDERR, 'Worker payload must be a JSON object.'.PHP_EOL);
        exit(2);
    }

    runConcurrencyWorker(
        $projectRoot,
        $mode,
        $payload,
        (string) ($argv[4] ?? ''),
        (string) ($argv[5] ?? ''),
        (string) ($argv[6] ?? ''),
        (string) ($argv[7] ?? ''),
    );
}

/*
|--------------------------------------------------------------------------
| Parent orchestration
|--------------------------------------------------------------------------
*/

try {
    $databaseEnvironment = mariadbConcurrencyEnvironment();
    bootConcurrencyApplication($projectRoot);

    if (config('database.default') !== 'mariadb') {
        throw new RuntimeException('Laravel did not boot with the explicit MariaDB test connection.');
    }

    $connection = DB::connection();
    $metadata = $connection->selectOne(
        'SELECT VERSION() AS version, @@version_comment AS flavor, '.
        '@@default_storage_engine AS engine, @@character_set_server AS charset, '.
        '@@collation_server AS collation, DATABASE() AS database_name',
    );

    if (
        !str_starts_with((string) $metadata->version, '12.3.4-MariaDB')
        || stripos((string) $metadata->flavor, 'MariaDB') === false
        || strcasecmp((string) $metadata->engine, 'InnoDB') !== 0
        || (string) $metadata->charset !== 'utf8mb4'
        || (string) $metadata->collation !== 'utf8mb4_unicode_ci'
        || (string) $metadata->database_name !== $databaseEnvironment['DB_DATABASE']
    ) {
        throw new RuntimeException('The concurrency harness requires the exact disposable MariaDB 12.3.4/InnoDB/utf8mb4 test connection.');
    }

    if (
        !Schema::hasTable('bookings')
        || !Schema::hasTable('booking_locks')
        || !Schema::hasTable('booking_notification_deliveries')
        || !Schema::hasTable('workspace_feature_invoices')
        || !Schema::hasTable('workspace_feature_selections')
        || !Schema::hasTable('jobs')
    ) {
        throw new RuntimeException('The complete Candidate migrations must run before the concurrency harness.');
    }

    $workerEnvironment = array_merge(
        is_array(getenv()) ? getenv() : [],
        $databaseEnvironment,
        [
            'APP_KEY' => (string) config('app.key'),
            'APP_ENV' => 'testing',
            'APP_DEBUG' => 'false',
            'QUEUE_CONNECTION' => 'database',
            'MAIL_MAILER' => 'array',
        ],
    );

    app(ModuleSeeder::class)->run();
    app(BusinessTypeSeeder::class)->run();

    $suffix = bin2hex(random_bytes(6));
    $owner = User::factory()->create([
        'name' => 'MariaDB Concurrency Owner',
        'email' => 'mariadb-concurrency-'.$suffix.'@example.test',
    ]);

    $businessType = BusinessType::query()
        ->where('slug', 'clinic')
        ->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle($owner, $businessType, [
        'name' => 'MariaDB Concurrency '.$suffix,
        'name_en' => 'MariaDB Concurrency '.$suffix,
        'name_ar' => 'اختبار تزامن ماريا',
        'slug' => 'mariadb-concurrency-'.$suffix,
        'timezone' => 'Africa/Cairo',
        'locale' => 'en',
    ]);

    app(CurrentTenant::class)->set($tenant);

    $service = app(CreateService::class)->handle([
        'name' => [
            'en' => 'Concurrent Appointment',
            'ar' => 'موعد متزامن',
        ],
        'price_minor' => 25000,
        'duration_minutes' => 30,
        'buffer_minutes' => 0,
    ]);

    $bookingStart = CarbonImmutable::now('Africa/Cairo')
        ->addDays(14)
        ->startOfDay()
        ->setTime(10, 0);

    app(SetBusinessWorkingHours::class)->handle([
        [
            'day_of_week' => DayOfWeek::from($bookingStart->dayOfWeekIso)->value,
            'opens_at' => '09:00',
            'closes_at' => '17:00',
        ],
    ]);

    $bookingResults = runConcurrentWorkers(
        $projectRoot,
        'booking',
        [
            [
                'tenant_id' => (int) $tenant->getKey(),
                'service_id' => (int) $service->getKey(),
                'starts_at' => $bookingStart->setTimezone('UTC')->toIso8601String(),
                'customer_name' => 'Concurrent Customer One',
                'phone' => '+201000000101',
            ],
            [
                'tenant_id' => (int) $tenant->getKey(),
                'service_id' => (int) $service->getKey(),
                'starts_at' => $bookingStart->setTimezone('UTC')->toIso8601String(),
                'customer_name' => 'Concurrent Customer Two',
                'phone' => '+201000000102',
            ],
        ],
        $workerEnvironment,
    );

    $createdBookings = array_values(array_filter(
        $bookingResults,
        static fn (array $result): bool => ($result['result'] ?? null) === 'created',
    ));
    $rejectedBookings = array_values(array_filter(
        $bookingResults,
        static fn (array $result): bool => ($result['result'] ?? null) === 'rejected',
    ));

    $slotBookingCount = Booking::withoutGlobalScopes()
        ->where('tenant_id', $tenant->getKey())
        ->where('service_id', $service->getKey())
        ->where('starts_at', $bookingStart->setTimezone('UTC')->format('Y-m-d H:i:s'))
        ->count();

    if (
        count($createdBookings) !== 1
        || count($rejectedBookings) !== 1
        || ($rejectedBookings[0]['reason'] ?? null) !== __('app.booking_ui.selected_time_unavailable')
        || $slotBookingCount !== 1
    ) {
        throw new RuntimeException('Multi-process booking contention did not produce exactly one accepted booking and one expected slot-conflict rejection.');
    }

    $bookingId = (int) $createdBookings[0]['booking_id'];
    echo "PASS multi-process booking slot: one accepted, one rejected, one persisted.\n";

    $dueAt = CarbonImmutable::now('UTC')->subDay()->startOfSecond();
    $module = Module::query()->where('key', 'inventory')->firstOrFail();
    $module->forceFill(['pricing_mode' => ModulePricingMode::Paid])->save();

    $modulePrice = ModulePrice::query()->create([
        'module_id' => $module->getKey(),
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'amount_minor' => 25000,
        'is_active' => true,
        'starts_at' => $dueAt->subMonth(),
    ]);

    $billingAccount = WorkspaceFeatureBillingAccount::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'currency' => 'EGP',
        'status' => WorkspaceFeatureBillingAccountStatus::Active,
        'trial_ends_at' => null,
        'billing_anchor_at' => $dueAt,
        'current_period_start' => $dueAt->subMonth(),
        'current_period_end' => $dueAt,
        'next_invoice_at' => $dueAt,
    ]);

    WorkspaceFeatureSelection::withoutGlobalScopes()->create([
        'tenant_id' => $tenant->getKey(),
        'billing_account_id' => $billingAccount->getKey(),
        'module_id' => $module->getKey(),
        'module_price_id' => $modulePrice->getKey(),
        'reference' => 'WFS-'.$suffix,
        'status' => WorkspaceFeatureSelectionStatus::Active,
        'amount_minor' => 25000,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'price_snapshot' => [
            'module' => [
                'id' => (int) $module->getKey(),
                'key' => 'inventory',
                'name' => $module->name,
            ],
            'price' => [
                'id' => (int) $modulePrice->getKey(),
                'amount_minor' => 25000,
                'currency' => 'EGP',
                'billing_period' => 'monthly',
            ],
            'billing_model' => 'consolidated_workspace_invoice',
        ],
        'selected_at' => $dueAt->subDays(2),
        'activated_at' => $dueAt->subDays(2),
        'current_period_start' => $dueAt->subDays(2),
        'current_period_end' => $dueAt,
        'next_invoice_at' => $dueAt,
    ]);

    $invoicePayloads = array_fill(0, 4, [
        'billing_account_id' => (int) $billingAccount->getKey(),
    ]);

    $invoiceResults = runConcurrentWorkers(
        $projectRoot,
        'invoice',
        $invoicePayloads,
        $workerEnvironment,
    );

    $invoiceIds = array_values(array_unique(array_map(
        static fn (array $result): int => (int) ($result['invoice_id'] ?? 0),
        $invoiceResults,
    )));

    $invoiceCount = WorkspaceFeatureInvoice::withoutGlobalScopes()
        ->where('billing_account_id', $billingAccount->getKey())
        ->count();

    if (count($invoiceIds) !== 1 || $invoiceIds[0] < 1 || $invoiceCount !== 1) {
        throw new RuntimeException('Concurrent invoice generation created more than one invoice or returned inconsistent IDs.');
    }

    echo "PASS multi-process invoice idempotency: four workers returned one invoice ID.\n";

    $booking = Booking::withoutGlobalScopes()->findOrFail($bookingId);

    $delivery = BookingNotificationDelivery::query()->create([
        'tenant_id' => $tenant->getKey(),
        'booking_id' => $booking->getKey(),
        'kind' => 'created',
        'channel' => 'mail',
        'delivery_key' => hash('sha256', 'mariadb-concurrency-outbox-'.$suffix),
        'status' => 'pending',
        'attempts' => 0,
        'starts_at' => $booking->starts_at,
        'available_at' => CarbonImmutable::now('UTC')->subMinute(),
        'metadata' => ['source' => 'disposable_mariadb_concurrency_test'],
    ]);

    $outboxResults = runConcurrentWorkers(
        $projectRoot,
        'outbox',
        [
            ['delivery_id' => (int) $delivery->getKey()],
            ['delivery_id' => (int) $delivery->getKey()],
        ],
        $workerEnvironment,
    );

    $delivery->refresh();
    $queuedDeliveryJobs = DB::table('jobs')
        ->where('queue', 'bookresa-live')
        ->get()
        ->filter(static function (object $job): bool {
            $payload = json_decode((string) $job->payload, true);

            return is_array($payload)
                && ($payload['displayName'] ?? null) === DeliverBookingNotification::class;
        });

    if (
        $delivery->status !== 'queued'
        || (int) $delivery->attempts !== 1
        || blank($delivery->dispatch_token)
        || $queuedDeliveryJobs->count() !== 1
        || count($outboxResults) !== 2
    ) {
        throw new RuntimeException('Concurrent Outbox dispatch did not produce exactly one fresh-token queued job.');
    }

    echo "PASS multi-process Outbox claim: one fresh-token job queued from two dispatchers.\n";

    $deadlockTable = 'bookresa_deadlock_'.$suffix;

    Schema::create($deadlockTable, function (Blueprint $table): void {
        $table->unsignedTinyInteger('id')->primary();
        $table->unsignedInteger('hits')->default(0);
    });

    DB::table($deadlockTable)->insert([
        ['id' => 1, 'hits' => 0],
        ['id' => 2, 'hits' => 0],
    ]);

    $deadlockResults = runConcurrentWorkers(
        $projectRoot,
        'deadlock',
        [
            ['table' => $deadlockTable, 'first_id' => 1, 'second_id' => 2],
            ['table' => $deadlockTable, 'first_id' => 2, 'second_id' => 1],
        ],
        $workerEnvironment,
        true,
    );

    $deadlockAttempts = array_map(
        static fn (array $result): int => (int) ($result['transaction_callback_attempts'] ?? 0),
        $deadlockResults,
    );

    $deadlockHits = DB::table($deadlockTable)->orderBy('id')->pluck('hits')->map(
        static fn ($value): int => (int) $value,
    )->all();

    Schema::dropIfExists($deadlockTable);

    if (
        count($deadlockResults) !== 2
        || count(array_filter($deadlockAttempts, static fn (int $attempts): bool => $attempts > 1)) < 1
        || $deadlockHits !== [2, 2]
    ) {
        throw new RuntimeException('The controlled InnoDB deadlock was not recovered by Laravel transaction retries.');
    }

    echo 'PASS real InnoDB deadlock: two transactions committed; callback attempts were '
        .implode(', ', $deadlockAttempts).".\n";

    echo "\nAll MariaDB multi-process concurrency checks passed.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, get_class($exception).': '.$exception->getMessage().PHP_EOL);
    exit(1);
}

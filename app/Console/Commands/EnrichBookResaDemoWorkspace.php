<?php

namespace App\Console\Commands;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus as BookingPaymentStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Booking\Models\BookingStatusHistory;
use App\Domain\Customer\Models\Customer;
use App\Domain\Identity\Services\TenantRoleProvisioner;
use App\Domain\Inventory\Actions\RecordInventoryStockMovement;
use App\Domain\Inventory\Models\InventoryCategory;
use App\Domain\Inventory\Models\InventoryProduct;
use App\Domain\Payment\Actions\RecordBookingCashMovement;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\BookingCashMovement;
use App\Domain\Payment\Models\Payment;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Scheduling\Enums\DayOfWeek;
use App\Domain\Service\Actions\SyncServiceAssignments;
use App\Domain\Service\Models\Service;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use RuntimeException;

final class EnrichBookResaDemoWorkspace extends Command
{
    protected $signature = 'bookresa:demo-enrich';

    protected $description = 'Idempotently add clearly-labelled showcase data to the existing public demo workspace.';

    public function handle(
        CurrentTenant $currentTenant,
        SyncServiceAssignments $syncServiceAssignments,
        RecordInventoryStockMovement $recordInventoryMovement,
        RecordBookingCashMovement $recordCashMovement,
        TenantRoleProvisioner $roleProvisioner,
    ): int {
        $tenant = Tenant::query()->where('slug', 'bookresa-demo-salon')->first();

        if (
            $tenant === null
            || !(bool) data_get($tenant->settings, 'demo.enabled', false)
            || data_get($tenant->settings, 'demo.visibility') !== 'public'
        ) {
            $this->error('The reserved public demo workspace was not found or is not marked as a public demo. No data was changed.');

            return self::FAILURE;
        }

        $owner = User::query()->where('email', 'bookresa-demo-owner@bookresa.com')->first();
        $viewer = User::query()->where('email', 'demo@bookresa.com')->first();

        $roleProvisioner->provisionRole($tenant, 'demo_viewer');

        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId((int) $tenant->getKey());

        try {
            $viewerHasDemoRole = $viewer?->hasRole('demo_viewer') ?? false;
        } finally {
            setPermissionsTeamId($previousTeamId);
        }

        if (
            $owner === null
            || $viewer === null
            || !$tenant->memberships()
                ->where('user_id', $owner->getKey())
                ->where('status', MembershipStatus::Active->value)
                ->exists()
            || !$tenant->memberships()
                ->where('user_id', $viewer->getKey())
                ->where('status', MembershipStatus::Active->value)
                ->exists()
            || !$viewerHasDemoRole
        ) {
            $this->error('The reserved demo owner/viewer accounts or their memberships could not be verified. No data was changed.');

            return self::FAILURE;
        }

        try {
            $result = $currentTenant->run($tenant, function () use (
                $tenant,
                $owner,
                $viewer,
                $syncServiceAssignments,
                $recordInventoryMovement,
                $recordCashMovement,
            ): array {
                return DB::transaction(function () use (
                    $tenant,
                    $owner,
                    $viewer,
                    $syncServiceAssignments,
                    $recordInventoryMovement,
                    $recordCashMovement,
                ): array {
                    $enabledModules = $this->syncDemoModules($tenant);
                    $services = $this->ensureServices();
                    $this->assignNewServicesToCurrentStaff($services, $syncServiceAssignments);
                    $customers = $this->ensureCustomers();
                    $bookings = $this->ensureBookings($tenant, $owner, $services, $customers);
                    $payments = $this->ensureDemoPaymentAttempts($tenant, $bookings);
                    $cashMovements = $this->ensureCashExamples($recordCashMovement);
                    $inventory = $this->ensureInventory($recordInventoryMovement, (int) $owner->getKey());
                    $notifications = $this->ensureNotifications($tenant, $viewer, $bookings, $payments, $inventory);

                    return [
                        'services' => Service::query()->count(),
                        'staff' => StaffProfile::query()->count(),
                        'customers' => Customer::query()->count(),
                        'bookings' => Booking::query()->count(),
                        'enabled_modules' => $enabledModules,
                        'payments' => Payment::query()->where('provider', 'demo')->count(),
                        'cash_movements' => $cashMovements,
                        'inventory_products' => InventoryProduct::query()->count(),
                        'inventory_movements' => $inventory['movements'],
                        'notifications' => $notifications,
                    ];
                }, 3);
            });
        } catch (\Throwable $exception) {
            report($exception);
            $this->error('Demo enrichment failed safely. Review the application log; no existing records were deleted.');

            return self::FAILURE;
        }

        $this->info('BookResa demo showcase is ready. The command is safe to run again.');
        $this->table(
            ['Showcase area', 'Records'],
            [
                ['Services', (string) $result['services']],
                ['Staff members', (string) $result['staff']],
                ['Sample customers', (string) $result['customers']],
                ['Sample bookings', (string) $result['bookings']],
                ['Enabled showcase modules', (string) $result['enabled_modules']],
                ['Clearly-labelled demo payment attempts', (string) $result['payments']],
                ['Sample cash ledger movements', (string) $result['cash_movements']],
                ['Inventory products', (string) $result['inventory_products']],
                ['Inventory stock movements', (string) $result['inventory_movements']],
                ['Demo notifications', (string) $result['notifications']],
            ],
        );
        $this->warn('Payment attempts and cash/inventory records are demo samples only. No payment provider was called and no real funds or supplier stock changed.');
        $this->warn('Invoices and branches are intentionally not enabled in this demo because those workspace workflows are not complete product features.');

        return self::SUCCESS;
    }

    /**
     * @return int
     */
    private function syncDemoModules(Tenant $tenant): int
    {
        $allowed = (array) config('bookresa.demo.modules', config('bookresa.modules.core', []));
        $enabledCount = 0;

        foreach (Module::query()->orderBy('id')->get(['id', 'key', 'is_active']) as $module) {
            $enabled = $module->is_active && in_array($module->key, $allowed, true);

            TenantModule::withoutGlobalScopes()->updateOrCreate(
                ['tenant_id' => $tenant->getKey(), 'module_id' => $module->getKey()],
                ['enabled' => $enabled],
            );

            $enabledCount += (int) $enabled;
        }

        return $enabledCount;
    }

    /**
     * @return array<string, Service>
     */
    private function ensureServices(): array
    {
        $definitions = [
            'blow_dry' => [
                'name' => ['en' => 'Premium Blow Dry', 'ar' => 'سيشوار احترافي'],
                'description' => ['en' => 'A polished blow-dry finish with professional styling.', 'ar' => 'تصفيف وتجفيف احترافي للشعر بلمسة نهائية أنيقة.'],
                'price_minor' => 30000,
                'duration_minutes' => 30,
                'buffer_minutes' => 10,
            ],
            'facial' => [
                'name' => ['en' => 'Hydrating Facial', 'ar' => 'جلسة تنظيف وترطيب البشرة'],
                'description' => ['en' => 'A relaxing facial cleansing and hydration session.', 'ar' => 'جلسة مريحة لتنظيف البشرة وترطيبها.'],
                'price_minor' => 85000,
                'duration_minutes' => 60,
                'buffer_minutes' => 10,
            ],
            'pedicure' => [
                'name' => ['en' => 'Spa Pedicure', 'ar' => 'باديكير سبا'],
                'description' => ['en' => 'A complete foot-care and finishing session.', 'ar' => 'جلسة متكاملة للعناية بالقدمين والتشطيب.'],
                'price_minor' => 45000,
                'duration_minutes' => 45,
                'buffer_minutes' => 10,
            ],
        ];

        $services = [];

        foreach ($definitions as $key => $attributes) {
            $service = Service::query()
                ->where('name->en', $attributes['name']['en'])
                ->first();

            if ($service === null) {
                $service = Service::query()->create([
                    ...$attributes,
                    'currency' => 'EGP',
                    'is_active' => true,
                ]);
            }

            $services[$key] = $service;
        }

        return $services;
    }

    /**
     * @param  array<string, Service>  $services
     */
    private function assignNewServicesToCurrentStaff(array $services, SyncServiceAssignments $syncServiceAssignments): void
    {
        $newServiceIds = array_map(
            static fn (Service $service): int => (int) $service->getKey(),
            array_values($services),
        );

        foreach (StaffProfile::query()->with('services')->get() as $member) {
            $existingIds = $member->services->modelKeys();
            $syncServiceAssignments->handle(
                $member,
                array_values(array_unique([...$existingIds, ...$newServiceIds])),
            );
        }
    }

    /**
     * @return array<string, Customer>
     */
    private function ensureCustomers(): array
    {
        $definitions = [
            'mona' => ['name' => 'Mona Ibrahim', 'email' => 'mona.demo@example.test'],
            'salma' => ['name' => 'Salma Tarek', 'email' => 'salma.demo@example.test'],
            'hany' => ['name' => 'Hany Mostafa', 'email' => 'hany.demo@example.test'],
            'reem' => ['name' => 'Reem Adel', 'email' => 'reem.demo@example.test'],
        ];

        $customers = [];

        foreach ($definitions as $key => $definition) {
            $customer = Customer::query()->where('email', $definition['email'])->first();

            if ($customer !== null && ! (bool) data_get($customer->metadata, 'demo_record', false)) {
                throw new RuntimeException("Reserved demo customer email [{$definition['email']}] belongs to a non-demo record.");
            }

            if ($customer === null) {
                $customer = Customer::query()->create([
                    ...$definition,
                    'normalized_phone' => null,
                    'phone' => null,
                    'metadata' => ['demo_record' => true, 'showcase' => true],
                    'first_seen_at' => CarbonImmutable::now('UTC')->subDays(30),
                    'last_seen_at' => CarbonImmutable::now('UTC'),
                ]);
            }

            $customers[$key] = $customer;
        }

        foreach ([
            'sara' => 'sara.demo@example.test',
            'omar' => 'omar.demo@example.test',
            'nada' => 'nada.demo@example.test',
            'layla' => 'layla.demo@example.test',
        ] as $key => $email) {
            $customers[$key] = Customer::query()->where('email', $email)->firstOrFail();
        }

        return $customers;
    }

    /**
     * @param  array<string, Service>  $services
     * @param  array<string, Customer>  $customers
     * @return array<string, Booking>
     */
    private function ensureBookings(
        Tenant $tenant,
        User $owner,
        array $services,
        array $customers,
    ): array {
        $staff = StaffProfile::query()->orderBy('id')->get()->values();

        if ($staff->count() < 2) {
            throw new RuntimeException('The demo showcase requires the two existing demo staff profiles.');
        }

        $serviceMap = Service::query()->get()->keyBy(fn (Service $service): string => (string) data_get($service->name, 'en'));
        $serviceKeys = [
            'blow_dry' => 'Premium Blow Dry',
            'facial' => 'Hydrating Facial',
            'pedicure' => 'Spa Pedicure',
        ];

        foreach ($serviceKeys as $key => $name) {
            $services[$key] = $serviceMap->get($name)
                ?? throw new RuntimeException("Missing demo showcase service [{$name}].");
        }

        $definitions = [
            ['BR-DEMO-X0001', -6, '11:00', 'mona', 'facial', 0, BookingStatus::Completed, 'cash'],
            ['BR-DEMO-X0002', -8, '16:00', 'salma', 'pedicure', 1, BookingStatus::Completed, 'cash'],
            ['BR-DEMO-X0003', -10, '12:00', 'hany', 'blow_dry', 0, BookingStatus::Completed, 'cash'],
            ['BR-DEMO-X0004', -12, '17:00', 'reem', 'facial', 1, BookingStatus::Cancelled, 'online'],
            ['BR-DEMO-X0005', -14, '11:00', 'sara', 'pedicure', 0, BookingStatus::Cancelled, 'online'],
            ['BR-DEMO-X0006', -16, '16:00', 'omar', 'blow_dry', 1, BookingStatus::NoShow, 'cash'],
            ['BR-DEMO-X0007', 1, '19:00', 'nada', 'facial', 0, BookingStatus::Confirmed, 'cash'],
            ['BR-DEMO-X0008', 2, '18:00', 'layla', 'pedicure', 1, BookingStatus::Pending, 'cash'],
            ['BR-DEMO-X0009', 4, '12:00', 'mona', 'blow_dry', 0, BookingStatus::Confirmed, 'cash'],
            ['BR-DEMO-X0010', 6, '17:00', 'salma', 'facial', 1, BookingStatus::Pending, 'online'],
        ];

        $result = [];

        foreach ($definitions as [$reference, $offset, $time, $customerKey, $serviceKey, $staffIndex, $status, $method]) {
            $booking = Booking::query()->where('booking_reference', $reference)->first();

            if ($booking !== null && ! str_contains((string) $booking->notes, 'DEMO SAMPLE ONLY')) {
                throw new RuntimeException("Reserved demo booking reference [{$reference}] is not marked as a demo record.");
            }

            if ($booking === null) {
                $existingReference = Booking::withoutGlobalScopes()->where('booking_reference', $reference)->first();

                if ($existingReference !== null && (int) $existingReference->tenant_id !== (int) $tenant->getKey()) {
                    throw new RuntimeException("Reserved demo booking reference [{$reference}] belongs to another workspace.");
                }

                $direction = $offset < 0 ? -1 : 1;
                $date = $this->moveToOpenDay(
                    CarbonImmutable::now('Africa/Cairo')->startOfDay()->addDays($offset),
                    $direction,
                );
                $service = $services[$serviceKey];
                $member = $staff->get($staffIndex);
                $customer = $customers[$customerKey];
                $startsAt = CarbonImmutable::parse($date->toDateString().' '.$time, 'Africa/Cairo');
                $endsAt = $startsAt->addMinutes((int) $service->duration_minutes);

                $booking = Booking::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'customer_id' => $customer->getKey(),
                    'service_id' => $service->getKey(),
                    'staff_id' => $member->getKey(),
                    'service_name_snapshot' => $service->name,
                    'service_price_minor_snapshot' => $service->price_minor,
                    'service_currency_snapshot' => $service->currency,
                    'service_duration_minutes_snapshot' => $service->duration_minutes,
                    'service_buffer_minutes_snapshot' => $service->buffer_minutes,
                    'starts_at' => $startsAt->utc(),
                    'ends_at' => $endsAt->utc(),
                    'block_ends_at' => $endsAt->addMinutes((int) $service->buffer_minutes)->utc(),
                    'status' => $status,
                    'payment_status' => BookingPaymentStatus::Unpaid,
                    'payment_method' => $method,
                    'booking_reference' => $reference,
                    'notes' => 'DEMO SAMPLE ONLY — no real customer appointment was made.',
                ]);

                BookingStatusHistory::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'booking_id' => $booking->getKey(),
                    'from_status' => null,
                    'to_status' => $status->value,
                    'changed_by' => $owner->getKey(),
                    'reason' => 'Demo showcase sample record. No real appointment was made.',
                    'created_at' => CarbonImmutable::now('UTC'),
                ]);
            }

            $result[$reference] = $booking;
        }

        return $result;
    }

    /**
     * @param  array<string, Booking>  $bookings
     * @return array<string, Payment>
     */
    private function ensureDemoPaymentAttempts(Tenant $tenant, array $bookings): array
    {
        $definitions = [
            ['BR-DEMO-X0004', 'BRDEMO-TRY-0001', PaymentStatus::Failed, 'demo-showcase-payment-failed-001'],
            ['BR-DEMO-X0005', 'BRDEMO-TRY-0002', PaymentStatus::Cancelled, 'demo-showcase-payment-cancelled-002'],
            ['BR-DEMO-X0010', 'BRDEMO-TRY-0003', PaymentStatus::Pending, 'demo-showcase-payment-pending-003'],
        ];

        $payments = [];

        foreach ($definitions as [$bookingReference, $paymentReference, $status, $idempotencyKey]) {
            $booking = $bookings[$bookingReference]
                ?? throw new RuntimeException("Missing demo payment booking [{$bookingReference}].");

            $payment = Payment::withoutGlobalScopes()->where('reference', $paymentReference)->first();

            if ($payment === null) {
                $payment = Payment::withoutGlobalScopes()->create([
                    'tenant_id' => $tenant->getKey(),
                    'payable_type' => (new Booking)->getMorphClass(),
                    'payable_id' => $booking->getKey(),
                    'reference' => $paymentReference,
                    'provider' => 'demo',
                    'provider_reference' => null,
                    'amount_minor' => (int) $booking->service_price_minor_snapshot,
                    'refunded_amount_minor' => 0,
                    'currency' => $booking->service_currency_snapshot,
                    'status' => $status,
                    'method' => 'card',
                    'idempotency_key' => $idempotencyKey,
                    'metadata' => [
                        'demo_record' => true,
                        'showcase' => true,
                        'explanation' => 'Simulated payment attempt. No payment provider was called and no funds were collected.',
                    ],
                ]);
            } elseif (
                (int) $payment->tenant_id !== (int) $tenant->getKey()
                || (int) $payment->payable_id !== (int) $booking->getKey()
                || $payment->payable_type !== (new Booking)->getMorphClass()
                || $payment->provider !== 'demo'
                || $payment->status !== $status
                || ! (bool) data_get($payment->metadata, 'demo_record', false)
            ) {
                throw new RuntimeException("Reserved demo payment reference [{$paymentReference}] is already in use by another record.");
            }

            $payments[$bookingReference] = $payment;
        }

        return $payments;
    }

    private function ensureCashExamples(RecordBookingCashMovement $recordCashMovement): int
    {
        $examples = [
            ['BR-DEMO-00001', 'collection', 25000, 'DEMO-CASH-COLLECTION-001'],
            ['BR-DEMO-00001', 'refund', 5000, 'DEMO-CASH-REFUND-001'],
            ['BR-DEMO-00002', 'collection', 35000, 'DEMO-CASH-COLLECTION-002'],
            ['BR-DEMO-00003', 'collection', 45000, 'DEMO-CASH-COLLECTION-003'],
        ];

        foreach ($examples as [$bookingReference, $type, $amountMinor, $externalReference]) {
            $booking = Booking::query()->where('booking_reference', $bookingReference)->first();

            if ($booking === null || $booking->status !== BookingStatus::Completed || $booking->payment_method !== 'cash') {
                continue;
            }

            $existing = BookingCashMovement::query()->where('external_reference', $externalReference)->first();

            if ($existing !== null) {
                if (
                    (int) $existing->booking_id !== (int) $booking->getKey()
                    || $existing->type !== $type
                    || (int) $existing->amount_minor !== (int) $amountMinor
                    || $existing->currency !== (string) $booking->service_currency_snapshot
                    || ! str_contains((string) $existing->notes, 'DEMO SAMPLE ONLY')
                ) {
                    throw new RuntimeException("Reserved demo cash reference [{$externalReference}] is attached to another booking.");
                }

                continue;
            }

            $recordCashMovement->handle(
                $booking,
                $type,
                $amountMinor,
                $externalReference,
                'DEMO SAMPLE ONLY — no real cash was collected or refunded.',
            );
        }

        return BookingCashMovement::query()->count();
    }

    /**
     * @return array{products:int,movements:int,low_stock:int}
     */
    private function ensureInventory(RecordInventoryStockMovement $recordMovement, int $ownerId): array
    {
        $categories = [
            'hair' => ['name' => ['en' => 'Hair Care', 'ar' => 'العناية بالشعر'], 'sort_order' => 1],
            'color' => ['name' => ['en' => 'Color & Styling', 'ar' => 'الصبغات والتصفيف'], 'sort_order' => 2],
            'nails' => ['name' => ['en' => 'Nail Care', 'ar' => 'العناية بالأظافر'], 'sort_order' => 3],
        ];

        $categoryModels = [];

        foreach ($categories as $key => $attributes) {
            $category = InventoryCategory::query()->where('name->en', $attributes['name']['en'])->first();

            if ($category === null) {
                $category = InventoryCategory::query()->create($attributes);
            }

            $categoryModels[$key] = $category;
        }

        $products = [
            'shampoo' => [
                'sku' => 'DEMO-HC-001',
                'category' => 'hair',
                'name' => ['en' => 'Professional Shampoo 500ml', 'ar' => 'شامبو احترافي ٥٠٠ مل'],
                'description' => ['en' => 'Professional salon shampoo for daily use.', 'ar' => 'شامبو احترافي للاستخدام اليومي داخل الصالون.'],
                'cost_minor' => 4500, 'selling_price_minor' => 8500, 'reorder_level' => '4.000',
                'movements' => [['receipt', '24.000', null], ['issue', '6.000', null]],
            ],
            'conditioner' => [
                'sku' => 'DEMO-HC-002',
                'category' => 'hair',
                'name' => ['en' => 'Nourishing Conditioner', 'ar' => 'بلسم مغذٍ للشعر'],
                'description' => ['en' => 'Nourishing conditioner for treated hair.', 'ar' => 'بلسم مغذٍ للشعر المعالج.'],
                'cost_minor' => 4000, 'selling_price_minor' => 7800, 'reorder_level' => '4.000',
                'movements' => [['receipt', '12.000', null], ['issue', '9.000', null]],
            ],
            'mask' => [
                'sku' => 'DEMO-HC-003',
                'category' => 'hair',
                'name' => ['en' => 'Repair Hair Mask', 'ar' => 'ماسك إصلاح الشعر'],
                'description' => ['en' => 'Deep repair mask for damaged hair.', 'ar' => 'ماسك علاجي لإصلاح الشعر التالف.'],
                'cost_minor' => 7200, 'selling_price_minor' => 12000, 'reorder_level' => '3.000',
                'movements' => [['receipt', '10.000', null], ['adjustment', null, '8.000']],
            ],
            'color' => [
                'sku' => 'DEMO-CS-001',
                'category' => 'color',
                'name' => ['en' => 'Hair Color Kit', 'ar' => 'مجموعة صبغة الشعر'],
                'description' => ['en' => 'Professional color kit for salon services.', 'ar' => 'مجموعة ألوان احترافية لخدمات الصالون.'],
                'cost_minor' => 11000, 'selling_price_minor' => 16500, 'reorder_level' => '5.000',
                'movements' => [['receipt', '20.000', null], ['issue', '4.000', null]],
            ],
            'polish' => [
                'sku' => 'DEMO-NL-001',
                'category' => 'nails',
                'name' => ['en' => 'Nail Polish Collection', 'ar' => 'مجموعة طلاء أظافر'],
                'description' => ['en' => 'A range of salon nail polish colors.', 'ar' => 'مجموعة ألوان متنوعة لطلاء الأظافر.'],
                'cost_minor' => 2500, 'selling_price_minor' => 5000, 'reorder_level' => '3.000',
                'movements' => [['receipt', '12.000', null], ['issue', '12.000', null]],
            ],
            'oil' => [
                'sku' => 'DEMO-NL-002',
                'category' => 'nails',
                'name' => ['en' => 'Cuticle Care Oil', 'ar' => 'زيت العناية بالجلد المحيط بالأظافر'],
                'description' => ['en' => 'Nail and cuticle care oil.', 'ar' => 'زيت للعناية بالأظافر والجلد المحيط بها.'],
                'cost_minor' => 3100, 'selling_price_minor' => 6500, 'reorder_level' => '2.000',
                'movements' => [['receipt', '8.000', null], ['issue', '1.000', null]],
            ],
        ];

        foreach ($products as $key => $definition) {
            $product = InventoryProduct::query()->where('sku', $definition['sku'])->first();

            if ($product !== null && (
                data_get($product->name, 'en') !== $definition['name']['en']
                || (int) $product->cost_minor !== (int) $definition['cost_minor']
            )) {
                throw new RuntimeException("Reserved demo inventory SKU [{$definition['sku']}] belongs to a different product.");
            }

            if ($product === null) {
                $product = InventoryProduct::query()->create([
                    'category_id' => $categoryModels[$definition['category']]->getKey(),
                    'name' => $definition['name'],
                    'description' => $definition['description'],
                    'sku' => $definition['sku'],
                    'unit' => 'piece',
                    'cost_minor' => $definition['cost_minor'],
                    'selling_price_minor' => $definition['selling_price_minor'],
                    'currency' => 'EGP',
                    'reorder_level' => $definition['reorder_level'],
                    'is_active' => true,
                ]);
            }

            foreach ($definition['movements'] as $index => [$type, $quantity, $countedQuantity]) {
                $movementKey = $key.'-'.($index + 1);
                $recordMovement->handle($product, [
                    'type' => $type,
                    'quantity' => $quantity,
                    'counted_quantity' => $countedQuantity,
                    'idempotency_key' => $this->demoUuid('inventory:'.$movementKey),
                    'external_reference' => 'DEMO-STOCK-'.$movementKey,
                    'notes' => 'DEMO SAMPLE ONLY — no real supplier purchase or stock movement occurred.',
                ], $ownerId);
            }
        }

        return [
            'products' => InventoryProduct::query()->count(),
            'movements' => DB::table('inventory_stock_movements')->where('tenant_id', app(CurrentTenant::class)->idOrFail())->count(),
            'low_stock' => InventoryProduct::query()->get()->filter(fn (InventoryProduct $product): bool => $product->isLowStock())->count(),
        ];
    }

    /**
     * @param  array<string, Booking>  $bookings
     * @param  array<string, Payment>  $payments
     * @param  array{products:int,movements:int,low_stock:int}  $inventory
     */
    private function ensureNotifications(
        Tenant $tenant,
        User $viewer,
        array $bookings,
        array $payments,
        array $inventory,
    ): int {
        $samples = [
            [
                'key' => 'booking-created',
                'type' => 'booking_created',
                'booking' => $bookings['BR-DEMO-X0001'],
                'title' => ['en' => 'New demo booking', 'ar' => 'حجز تجريبي جديد'],
                'message' => ['en' => 'A sample customer booking was added to showcase the booking workflow. No customer was contacted.', 'ar' => 'تمت إضافة حجز تجريبي لعرض دورة الحجز. لم يتم التواصل مع أي عميل.'],
            ],
            [
                'key' => 'payment-failed',
                'type' => 'payment_failed',
                'payment' => $payments['BR-DEMO-X0004'],
                'title' => ['en' => 'Demo payment attempt failed', 'ar' => 'فشلت محاولة دفع تجريبية'],
                'message' => ['en' => 'This is a simulated card-payment failure. No payment provider was called and no funds were collected.', 'ar' => 'هذه محاولة دفع فاشلة محاكاة فقط. لم يتم الاتصال بمزود الدفع ولم يتم تحصيل أي مبالغ.'],
            ],
            [
                'key' => 'inventory-low-stock',
                'type' => 'inventory_low_stock',
                'title' => ['en' => 'Demo inventory needs attention', 'ar' => 'تنبيه تجريبي للمخزون'],
                'message' => ['en' => 'Some sample products are at or below their reorder levels.', 'ar' => 'بعض المنتجات التجريبية وصلت إلى حد إعادة الطلب أو أقل منه.'],
                'stage' => 'demo_sample',
            ],
        ];

        foreach ($samples as $sample) {
            $id = $this->demoUuid('notification:'.$sample['key']);
            if (DB::table('notifications')->where('id', $id)->exists()) {
                continue;
            }

            $data = [
                'type' => $sample['type'],
                'tenant_id' => $tenant->getKey(),
                'title' => $sample['title'],
                'message' => $sample['message'],
                'demo_record' => true,
            ];

            if (isset($sample['booking'])) {
                $data['booking_id'] = $sample['booking']->getKey();
                $data['booking_reference'] = $sample['booking']->booking_reference;
            }

            if (isset($sample['payment'])) {
                $data['payment_id'] = $sample['payment']->getKey();
                $data['payment_reference'] = $sample['payment']->reference;
                $data['amount_minor'] = $sample['payment']->amount_minor;
                $data['currency'] = $sample['payment']->currency;
            }

            if (isset($sample['stage'])) {
                $data['stage'] = $sample['stage'];
                $data['inventory_products'] = $inventory['products'];
                $data['low_stock_products'] = $inventory['low_stock'];
            }

            DB::table('notifications')->insert([
                'id' => $id,
                'type' => 'demo.sample',
                'notifiable_type' => $viewer->getMorphClass(),
                'notifiable_id' => $viewer->getKey(),
                'data' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return DB::table('notifications')
            ->where('notifiable_type', $viewer->getMorphClass())
            ->where('notifiable_id', $viewer->getKey())
            ->whereRaw("JSON_EXTRACT(data, '$.tenant_id') = ?", [$tenant->getKey()])
            ->count();
    }

    private function moveToOpenDay(CarbonImmutable $date, int $direction): CarbonImmutable
    {
        while ($date->dayOfWeekIso === DayOfWeek::Friday->value) {
            $date = $direction < 0 ? $date->subDay() : $date->addDay();
        }

        return $date;
    }

    private function demoUuid(string $seed): string
    {
        $hex = substr(hash('sha256', 'bookresa-demo-showcase:'.$seed), 0, 32);

        return substr($hex, 0, 8).'-'
            .substr($hex, 8, 4).'-5'
            .substr($hex, 13, 3).'-8'
            .substr($hex, 17, 3).'-'
            .substr($hex, 20, 12);
    }
}

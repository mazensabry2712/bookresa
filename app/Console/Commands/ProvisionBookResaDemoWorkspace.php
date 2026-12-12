<?php

namespace App\Console\Commands;

use App\Domain\Booking\Enums\BookingStatus;
use App\Domain\Booking\Enums\PaymentStatus as BookingPaymentStatus;
use App\Domain\Booking\Models\Booking;
use App\Domain\Booking\Models\BookingStatusHistory;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Customer\Models\Customer;
use App\Domain\Identity\Services\TenantRoleProvisioner;
use App\Domain\Module\Models\Module;
use App\Domain\Module\Models\TenantModule;
use App\Domain\Scheduling\Enums\DayOfWeek;
use App\Domain\Scheduling\Models\BusinessBreak;
use App\Domain\Scheduling\Models\BusinessWorkingHour;
use App\Domain\Scheduling\Models\StaffWorkingHour;
use App\Domain\Service\Actions\SyncServiceAssignments;
use App\Domain\Service\Models\Service;
use App\Domain\Staff\Actions\AddStaffMember;
use App\Domain\Staff\Models\StaffProfile;
use App\Domain\Tenant\Enums\MembershipStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Models\TenantMembership;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

final class ProvisionBookResaDemoWorkspace extends Command
{
    protected $signature = 'bookresa:demo-provision';

    protected $description = 'Create an isolated, read-only public BookResa demo workspace with sample salon data.';

    public function handle(
        CreateBusiness $createBusiness,
        CurrentTenant $currentTenant,
        TenantRoleProvisioner $roleProvisioner,
        AddStaffMember $addStaffMember,
        SyncServiceAssignments $syncServiceAssignments,
    ): int {
        $slug = 'bookresa-demo-salon';
        $emails = [
            'bookresa-demo-owner@bookresa.com',
            'demo@bookresa.com',
            'bookresa-demo-stylist@bookresa.com',
            'bookresa-demo-specialist@bookresa.com',
        ];

        if (Tenant::withTrashed()->where('slug', $slug)->exists()) {
            $this->error("The reserved demo slug [{$slug}] already exists. No data was changed.");

            return self::FAILURE;
        }

        if (User::query()->whereIn('email', $emails)->exists()) {
            $this->error('A reserved demo email already belongs to an account. No data was changed.');

            return self::FAILURE;
        }

        $businessType = BusinessType::query()
            ->where('slug', 'beauty-salon')
            ->where('is_active', true)
            ->first();

        if ($businessType === null) {
            $this->error('The active beauty-salon business type was not found. No data was changed.');

            return self::FAILURE;
        }

        $viewerPassword = $this->generatePassword();

        $result = DB::transaction(function () use (
            $createBusiness,
            $currentTenant,
            $roleProvisioner,
            $addStaffMember,
            $syncServiceAssignments,
            $businessType,
            $slug,
            $viewerPassword,
        ): array {
            $owner = User::query()->create([
                'name' => 'BookResa Demo Owner',
                'email' => 'bookresa-demo-owner@bookresa.com',
                'password' => $this->generatePassword(),
            ]);
            $owner->forceFill(['email_verified_at' => now()])->save();

            $tenant = $createBusiness->handle($owner, $businessType, [
                'name' => 'Luna Beauty Lounge',
                'name_en' => 'Luna Beauty Lounge',
                'name_ar' => 'لونا بيوتي لاونج',
                'description_en' => 'A sample beauty studio created for BookResa product demonstrations.',
                'description_ar' => 'صالون تجريبي لعرض إمكانيات منصة BookResa.',
                'slug' => $slug,
                'timezone' => 'Africa/Cairo',
                'locale' => 'ar',
                'email' => 'demo@bookresa.com',
            ]);

            $tenantSettings = $tenant->settings ?? [];
            data_set($tenantSettings, 'onboarding.step', 'ready');
            data_set($tenantSettings, 'onboarding.completed', true);
            data_set($tenantSettings, 'demo.enabled', true);
            data_set($tenantSettings, 'demo.visibility', 'public');
            $tenant->forceFill(['settings' => $tenantSettings])->save();

            $viewer = User::query()->create([
                'name' => 'BookResa Demo Viewer',
                'email' => 'demo@bookresa.com',
                'password' => $viewerPassword,
            ]);
            $viewer->forceFill(['email_verified_at' => now()])->save();

            TenantMembership::query()->create([
                'tenant_id' => $tenant->getKey(),
                'user_id' => $viewer->getKey(),
                'status' => MembershipStatus::Active,
                'is_primary' => false,
            ]);

            $viewerRole = $roleProvisioner->provisionRole($tenant, 'demo_viewer');
            $this->assignRole($viewer, $viewerRole, $tenant);

            return $currentTenant->run($tenant, function () use (
                $tenant,
                $owner,
                $addStaffMember,
                $syncServiceAssignments,
            ): array {
                $enabledModules = $this->syncDemoModules($tenant);
                $services = $this->createServices($tenant);

                $staff = $this->createStaff(
                    $tenant,
                    $addStaffMember,
                    $syncServiceAssignments,
                    $services,
                );

                $this->createBusinessSchedule($tenant, $staff);

                $customers = $this->createCustomers($tenant);
                $this->createBookings($tenant, $owner, $services, $staff, $customers);

                return [
                    'tenant' => $tenant->fresh(['profile', 'businessType']),
                    'services' => count($services),
                    'staff' => count($staff),
                    'customers' => count($customers),
                    'bookings' => Booking::query()->count(),
                    'enabled_modules' => $enabledModules,
                    'viewer' => User::query()->where('email', 'demo@bookresa.com')->firstOrFail(),
                ];
            });
        }, 3);

        $baseUrl = rtrim((string) config('bookresa.seo.canonical_url', config('app.url')), '/');
        $tenant = $result['tenant'];

        $this->newLine();
        $this->info('BookResa demo workspace created successfully.');
        $this->table(
            ['Item', 'Value'],
            [
                ['Workspace', (string) data_get($tenant->profile?->name, 'en', $slug)],
                ['Workspace URL', $baseUrl.'/workspace/'.$slug.'/dashboard'],
                ['Public booking page', $baseUrl.'/book/'.$slug],
                ['Login URL', $baseUrl.'/login'],
                ['Login email', 'demo@bookresa.com'],
                ['Login password', $viewerPassword],
                ['Access level', 'Read-only demo viewer'],
                ['Services', (string) $result['services']],
                ['Staff members', (string) $result['staff']],
                ['Sample customers', (string) $result['customers']],
                ['Sample bookings', (string) $result['bookings']],
                ['Enabled modules', (string) $result['enabled_modules']],
            ],
        );
        $this->warn('The password is shown once. Save it securely before closing this terminal.');
        $this->warn('This account is intended for public viewing. Do not assign it owner or administrator permissions.');

        return self::SUCCESS;
    }

    private function syncDemoModules(Tenant $tenant): int
    {
        $demoModuleKeys = (array) config('bookresa.demo.modules', config('bookresa.modules.core', []));
        $modules = Module::query()->orderBy('id')->get(['id', 'key', 'is_active']);
        $enabledCount = 0;

        foreach ($modules as $module) {
            $enabled = $module->is_active && in_array($module->key, $demoModuleKeys, true);

            TenantModule::withoutGlobalScopes()->updateOrCreate(
                [
                    'tenant_id' => $tenant->getKey(),
                    'module_id' => $module->getKey(),
                ],
                ['enabled' => $enabled],
            );

            $enabledCount += (int) $enabled;
        }

        return $enabledCount;
    }

    /**
     * @return array<string, Service>
     */
    private function createServices(Tenant $tenant): array
    {
        $definitions = [
            'haircut' => [
                'name' => ['en' => 'Signature Haircut', 'ar' => 'قص الشعر المميز'],
                'description' => ['en' => 'A tailored haircut and finishing.', 'ar' => 'قص وتصفيف شعر حسب الاختيار.'],
                'price_minor' => 25000,
                'duration_minutes' => 30,
                'buffer_minutes' => 10,
            ],
            'styling' => [
                'name' => ['en' => 'Hair Styling', 'ar' => 'تصفيف الشعر'],
                'description' => ['en' => 'Professional styling for your occasion.', 'ar' => 'تصفيف احترافي للمناسبات والإطلالات اليومية.'],
                'price_minor' => 40000,
                'duration_minutes' => 45,
                'buffer_minutes' => 10,
            ],
            'color' => [
                'name' => ['en' => 'Hair Color', 'ar' => 'صبغة الشعر'],
                'description' => ['en' => 'Color consultation and application.', 'ar' => 'استشارة لون وتطبيق الصبغة.'],
                'price_minor' => 120000,
                'duration_minutes' => 120,
                'buffer_minutes' => 15,
            ],
            'manicure' => [
                'name' => ['en' => 'Manicure', 'ar' => 'مانيكير'],
                'description' => ['en' => 'Nail care and finishing.', 'ar' => 'العناية بالأظافر والتشطيب.'],
                'price_minor' => 35000,
                'duration_minutes' => 45,
                'buffer_minutes' => 10,
            ],
            'care' => [
                'name' => ['en' => 'Hair Care Treatment', 'ar' => 'جلسة عناية بالشعر'],
                'description' => ['en' => 'A nourishing hair care session.', 'ar' => 'جلسة عناية وترطيب للشعر.'],
                'price_minor' => 55000,
                'duration_minutes' => 60,
                'buffer_minutes' => 10,
            ],
        ];

        $services = [];

        foreach ($definitions as $key => $definition) {
            $services[$key] = Service::query()->create([
                'tenant_id' => $tenant->getKey(),
                ...$definition,
                'currency' => 'EGP',
                'is_active' => true,
            ]);
        }

        return $services;
    }

    /**
     * @param  array<string, Service>  $services
     * @return array<string, StaffProfile>
     */
    private function createStaff(
        Tenant $tenant,
        AddStaffMember $addStaffMember,
        SyncServiceAssignments $syncServiceAssignments,
        array $services,
    ): array {
        $definitions = [
            'stylist' => [
                'name' => 'Mariam Adel',
                'email' => 'bookresa-demo-stylist@bookresa.com',
                'display_name' => 'Mariam Adel',
                'job_title' => 'Senior Hair Stylist',
                'phone' => null,
                'services' => ['haircut', 'styling', 'color'],
            ],
            'specialist' => [
                'name' => 'Nour Hassan',
                'email' => 'bookresa-demo-specialist@bookresa.com',
                'display_name' => 'Nour Hassan',
                'job_title' => 'Beauty & Nail Specialist',
                'phone' => null,
                'services' => ['styling', 'manicure', 'care'],
            ],
        ];

        $staff = [];

        foreach ($definitions as $key => $definition) {
            $user = User::query()->create([
                'name' => $definition['name'],
                'email' => $definition['email'],
                'password' => $this->generatePassword(),
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();

            $member = $addStaffMember->handle($user, 'staff', [
                'display_name' => $definition['display_name'],
                'job_title' => $definition['job_title'],
            ]);

            $serviceIds = collect($definition['services'])
                ->map(fn (string $serviceKey): int => (int) $services[$serviceKey]->getKey())
                ->all();

            $staff[$key] = $syncServiceAssignments->handle($member, $serviceIds);
        }

        return $staff;
    }

    /**
     * @param  array<string, StaffProfile>  $staff
     */
    private function createBusinessSchedule(Tenant $tenant, array $staff): void
    {
        foreach (DayOfWeek::cases() as $day) {
            $isClosed = $day === DayOfWeek::Friday;

            BusinessWorkingHour::query()->create([
                'tenant_id' => $tenant->getKey(),
                'day_of_week' => $day,
                'opens_at' => '10:00:00',
                'closes_at' => '21:00:00',
                'is_closed' => $isClosed,
            ]);

            if (! $isClosed) {
                BusinessBreak::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'day_of_week' => $day->value,
                    'starts_at' => '14:00:00',
                    'ends_at' => '14:30:00',
                    'label' => 'Daily break',
                ]);
            }

            foreach ($staff as $member) {
                StaffWorkingHour::query()->create([
                    'tenant_id' => $tenant->getKey(),
                    'staff_id' => $member->getKey(),
                    'day_of_week' => $day,
                    'opens_at' => '10:00:00',
                    'closes_at' => '21:00:00',
                    'is_closed' => $isClosed,
                ]);
            }
        }
    }

    /**
     * @return array<string, Customer>
     */
    private function createCustomers(Tenant $tenant): array
    {
        $definitions = [
            'sara' => ['name' => 'Sara Ahmed', 'email' => 'sara.demo@example.test'],
            'omar' => ['name' => 'Omar Khaled', 'email' => 'omar.demo@example.test'],
            'nada' => ['name' => 'Nada Samir', 'email' => 'nada.demo@example.test'],
            'layla' => ['name' => 'Layla Mostafa', 'email' => 'layla.demo@example.test'],
        ];

        $customers = [];

        foreach ($definitions as $key => $definition) {
            $customers[$key] = Customer::query()->create([
                'tenant_id' => $tenant->getKey(),
                'normalized_phone' => null,
                'name' => $definition['name'],
                'phone' => null,
                'email' => $definition['email'],
                'metadata' => ['demo_record' => true],
                'first_seen_at' => CarbonImmutable::now('UTC')->subDays(20),
                'last_seen_at' => CarbonImmutable::now('UTC'),
            ]);
        }

        return $customers;
    }

    /**
     * @param  array<string, Service>  $services
     * @param  array<string, StaffProfile>  $staff
     * @param  array<string, Customer>  $customers
     */
    private function createBookings(
        Tenant $tenant,
        User $owner,
        array $services,
        array $staff,
        array $customers,
    ): void {
        $now = CarbonImmutable::now('Africa/Cairo');
        $pastOne = $this->moveToOpenDay($now->subDays(3)->startOfDay(), -1);
        $pastTwo = $this->moveToOpenDay($pastOne->subDay(), -1);
        $futureOne = $this->moveToOpenDay($now->addDay()->startOfDay(), 1);
        $futureTwo = $this->moveToOpenDay($futureOne->addDay(), 1);
        $futureThree = $this->moveToOpenDay($futureTwo->addDay(), 1);

        $definitions = [
            [$pastOne, '11:00', 'sara', 'haircut', 'stylist', BookingStatus::Completed],
            [$pastOne, '16:00', 'omar', 'manicure', 'specialist', BookingStatus::Completed],
            [$pastTwo, '12:00', 'nada', 'color', 'stylist', BookingStatus::Completed],
            [$futureOne, '11:00', 'layla', 'styling', 'stylist', BookingStatus::Confirmed],
            [$futureOne, '16:00', 'sara', 'manicure', 'specialist', BookingStatus::Pending],
            [$futureTwo, '12:00', 'omar', 'haircut', 'stylist', BookingStatus::Confirmed],
            [$futureTwo, '16:00', 'nada', 'care', 'specialist', BookingStatus::Confirmed],
            [$futureThree, '11:00', 'layla', 'color', 'stylist', BookingStatus::Pending],
        ];

        foreach ($definitions as $index => [$date, $time, $customerKey, $serviceKey, $staffKey, $status]) {
            $service = $services[$serviceKey];
            $member = $staff[$staffKey];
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
                'payment_method' => 'cash',
                'booking_reference' => sprintf('BR-DEMO-%05d', $index + 1),
                'notes' => 'Sample booking for product demonstration.',
            ]);

            BookingStatusHistory::query()->create([
                'tenant_id' => $tenant->getKey(),
                'booking_id' => $booking->getKey(),
                'from_status' => null,
                'to_status' => $status->value,
                'changed_by' => $owner->getKey(),
                'reason' => 'Sample demonstration data.',
                'created_at' => CarbonImmutable::now('UTC'),
            ]);
        }
    }

    private function moveToOpenDay(CarbonImmutable $date, int $direction): CarbonImmutable
    {
        while ($date->dayOfWeekIso === DayOfWeek::Friday->value) {
            $date = $direction < 0 ? $date->subDay() : $date->addDay();
        }

        return $date;
    }

    private function assignRole(User $user, Role $role, Tenant $tenant): void
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($tenant->getKey());

        try {
            $user->syncRoles([$role]);
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }

    private function generatePassword(): string
    {
        return 'BR-Demo-'.strtoupper(bin2hex(random_bytes(16))).'!';
    }
}

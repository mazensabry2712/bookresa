<?php

use App\Domain\Billing\Models\Plan;
use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Service\Models\Service;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::forget('bookresa:sitemap:xml:v7');
    $this->seed([BusinessTypeSeeder::class, ModuleSeeder::class]);
});

afterEach(fn () => Cache::forget('bookresa:sitemap:xml:v7'));

test('Arabic is the default public language while English remains selectable', function (): void {
    config()->set('app.locale', 'ar');
    config()->set('bookresa.default_locale', 'ar');

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('lang="ar"', false)
        ->assertSee('dir="rtl"', false)
        ->assertSee('استقبل الحجوزات ونظّم جداول فريقك من مكان واحد.');

    $this->get(route('home', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('lang="en"', false)
        ->assertSee('dir="ltr"', false)
        ->assertSee('Accept online bookings and manage your team’s schedule in one place.');
});

test('marketing homepage identifies BookResa in English and Arabic', function (): void {
    $this->get(route('home', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('BookResa | Online Appointment Booking', false)
        ->assertSee('name="application-name" content="BookResa"', false)
        ->assertSee('property="og:site_name" content="BookResa"', false)
        ->assertSee('name="description"', false)
        ->assertSee('rel="canonical"', false)
        ->assertSee('hreflang="en"', false)
        ->assertSee('hreflang="ar"', false)
        ->assertSee('hreflang="x-default"', false)
        ->assertSee('"@type":"Organization"', false)
        ->assertSee('"@type":"WebSite"', false)
        ->assertSee('"name":"BookResa"', false)
        ->assertSee('"url":"https://bookresa.com/"', false)
        ->assertSee('"alternateName":["Book Resa","bookresa.com"]', false)
        ->assertSee('"@type":"SoftwareApplication"', false)
        ->assertSee('Online appointment booking', false);

    $this->get(route('features', ['locale' => 'en']))
        ->assertOk()
        ->assertDontSee('"@type":"WebSite"', false)
        ->assertSee('"@type":"WebPage"', false);

    $this->get(route('home', ['locale' => 'ar']))
        ->assertOk()
        ->assertSee('BookResa | نظام حجز المواعيد وإدارة الحجوزات', false)
        ->assertSee('استقبل الحجوزات ونظّم جداول فريقك من مكان واحد.', false)
        ->assertSee('نظام حجز المواعيد وإدارة الحجوزات', false);
});

test('www requests redirect to the canonical BookResa host', function (): void {
    $this->app['env'] = 'production';
    config()->set('bookresa.seo.canonical_url', 'https://bookresa.com');

    $this->get('https://www.bookresa.com/features?locale=ar')
        ->assertStatus(301)
        ->assertRedirect('https://bookresa.com/features?locale=ar');
});

test('legacy ENCAP localized URLs are permanently retired', function (): void {
    $legacyPaths = [
        '/en',
        '/ar',
        '/fr',
        '/ru',
        '/tr',
        '/en/farms',
        '/en/packing-stations',
        '/en/about',
        '/en/companies',
        '/en/frozen-products',
        '/en/products',
        '/en/products/onions',
        '/ar/about',
        '/ar/contact',
        '/ar/export',
        '/ar/frozen-products',
        '/ar/products',
        '/ru/export',
        '/fr/products',
        '/fr/products/garlic',
        '/fr/products/onions',
        '/fr/products/pomegranates',
        '/tr/products/onions',
        '/fr/export',
        '/tr/products',
        '/tr/products/peppers',
        '/tr/export',
    ];

    foreach ($legacyPaths as $path) {
        $this->get($path)
            ->assertGone()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    $this->get(route('home'))->assertOk();
    $this->get(route('features', ['locale' => 'ar']))->assertOk();
});

test('public booking page renders reusable seo metadata and structured data', function (): void {
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = Tenant::query()->create([
        'business_type_id' => $type->id,
        'slug' => 'seo-clinic',
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    $tenant->profile()->create([
        'name' => ['en' => 'SEO Clinic', 'ar' => 'عيادة SEO'],
        'description' => ['en' => 'A searchable clinic landing page.', 'ar' => 'صفحة عيادة قابلة للبحث.'],
        'phone' => '01000000000',
    ]);

    Service::query()->create([
        'tenant_id' => $tenant->id,
        'name' => ['en' => 'Consultation', 'ar' => 'استشارة'],
        'description' => ['en' => 'A bookable consultation.', 'ar' => 'استشارة متاحة للحجز.'],
        'price_minor' => 10000,
        'currency' => 'EGP',
        'duration_minutes' => 30,
        'buffer_minutes' => 0,
        'is_active' => true,
    ]);

    $this->get(route('public.booking.show', $tenant))
        ->assertOk()
        ->assertSee('<title>SEO Clinic — BookResa</title>', false)
        ->assertSee('name="description"', false)
        ->assertSee('name="robots" content="index,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1"', false)
        ->assertSee('rel="canonical"', false)
        ->assertSee('property="og:type"', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('https://schema.org', false)
        ->assertSee('SEO Clinic', false)
        ->assertSee('hreflang="x-default"', false);
});

test('public booking pages without an active service are noindex', function (): void {
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();
    $tenant = Tenant::query()->create([
        'business_type_id' => $type->id,
        'slug' => 'empty-seo-clinic',
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($tenant);

    $tenant->profile()->create([
        'name' => ['en' => 'Empty SEO Clinic', 'ar' => 'عيادة غير مكتملة'],
        'description' => ['en' => 'A workspace still being configured.', 'ar' => 'مساحة عمل قيد الإعداد.'],
    ]);

    $this->get(route('public.booking.show', $tenant))
        ->assertOk()
        ->assertSee('name="robots" content="noindex,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1"', false);
});

test('private setup and guest authentication pages send noindex metadata', function (): void {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('name="robots" content="noindex,nofollow,noarchive"', false);

    $user = User::factory()->create();
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $tenant = app(CreateBusiness::class)->handle(
        $user,
        $type,
        ['name' => 'Private SEO Tenant'],
    );

    $this->actingAs($user)
        ->withSession(['tenant_id' => $tenant->id])
        ->get(route('services.index', ['tenant' => $tenant->slug]))
        ->assertOk()
        ->assertSee('name="robots" content="noindex,nofollow,noarchive"', false);
});

test('sitemap includes public marketing and active bookable pages with language alternates', function (): void {
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $active = Tenant::query()->create([
        'business_type_id' => $type->id,
        'slug' => 'active-clinic',
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($active);

    $active->profile()->create([
        'name' => ['en' => 'Active Clinic', 'ar' => 'عيادة نشطة'],
        'description' => ['en' => 'An active clinic offering online appointments.', 'ar' => 'عيادة نشطة تتيح حجز المواعيد.'],
    ]);

    Service::query()->create([
        'tenant_id' => $active->id,
        'name' => ['en' => 'Consultation', 'ar' => 'استشارة'],
        'description' => ['en' => 'A bookable consultation.', 'ar' => 'استشارة متاحة للحجز.'],
        'price_minor' => 10000,
        'currency' => 'EGP',
        'duration_minutes' => 30,
        'buffer_minutes' => 0,
        'is_active' => true,
    ]);

    $notReady = Tenant::query()->create([
        'business_type_id' => $type->id,
        'slug' => 'not-ready-clinic',
        'status' => TenantStatus::Active,
    ]);

    app(CurrentTenant::class)->set($notReady);

    $notReady->profile()->create([
        'name' => ['en' => 'Not Ready Clinic', 'ar' => 'عيادة قيد الإعداد'],
        'description' => ['en' => 'No services configured yet.', 'ar' => 'لم تتم إضافة خدمات بعد.'],
    ]);

    $inactive = Tenant::query()->create([
        'business_type_id' => $type->id,
        'slug' => 'inactive-clinic',
        'status' => TenantStatus::Suspended,
    ]);

    $response = $this->get(route('sitemap'));

    $response->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertSee(route('home').'?locale=en', false)
        ->assertSee(route('home').'?locale=ar', false)
        ->assertSee(route('faq').'?locale=en', false)
        ->assertSee(route('faq').'?locale=ar', false)
        ->assertSee(route('public.booking.canonical.show', $active).'?locale=en', false)
        ->assertSee(route('public.booking.canonical.show', $active).'?locale=ar', false)
        ->assertSee('xmlns:xhtml="http://www.w3.org/1999/xhtml"', false)
        ->assertSee('hreflang="en"', false)
        ->assertSee('hreflang="ar"', false)
        ->assertSee('hreflang="x-default"', false)
        ->assertDontSee(route('public.booking.canonical.show', $notReady).'?locale=en', false)
        ->assertDontSee(route('public.booking.canonical.show', $notReady).'?locale=ar', false)
        ->assertDontSee(route('public.booking.canonical.show', $inactive).'?locale=en', false)
        ->assertDontSee(route('public.booking.canonical.show', $inactive).'?locale=ar', false);
});

test('public pricing never exposes legacy plans before the modular catalog is published', function (): void {
    Plan::query()->create([
        'name' => ['en' => 'Legacy Demo Package', 'ar' => 'باقة تجريبية قديمة'],
        'description' => ['en' => 'A retired package.', 'ar' => 'باقة متوقفة.'],
        'price_minor' => 99900,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'included_customer_limit' => 1000,
        'additional_customer_price_minor' => 0,
        'trial_days' => 0,
        'is_active' => true,
        'metadata' => ['legacy_fixture' => true],
    ]);

    $this->get(route('pricing'))
        ->assertOk()
        ->assertDontSee('Legacy Demo Package')
        ->assertDontSee('999.00')
        ->assertSee('name="robots" content="noindex,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1"', false);

    $this->get(route('sitemap'))
        ->assertOk()
        ->assertDontSee(route('pricing').'?locale=en', false)
        ->assertDontSee(route('pricing').'?locale=ar', false);
});

test('robots disallows private areas and points to sitemap', function (): void {
    $this->get(route('robots.txt'))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSee('Disallow: /dashboard/', false)
        ->assertSee('Disallow: /admin/', false)
        ->assertSee('Disallow: /onboarding/', false)
        ->assertSee('Sitemap: '.route('sitemap'), false);
});

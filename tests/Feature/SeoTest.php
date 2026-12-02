<?php

use App\Domain\Business\Actions\CreateBusiness;
use App\Domain\Business\Models\BusinessType;
use App\Domain\Tenant\Enums\TenantStatus;
use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;
use App\Models\User;
use Database\Seeders\BusinessTypeSeeder;
use Database\Seeders\ModuleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed([BusinessTypeSeeder::class, ModuleSeeder::class]);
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
        ->assertSee('Online appointment booking', false);

    $this->get(route('home', ['locale' => 'ar']))
        ->assertOk()
        ->assertSee('BookResa | نظام حجز المواعيد وإدارة الحجوزات', false)
        ->assertSee('نظام حجز مواعيد ينظم نشاطك وفريق عملك.', false);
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

    $this->get(route('public.booking.show', $tenant))
        ->assertOk()
        ->assertSee('<title>SEO Clinic — BookResa</title>', false)
        ->assertSee('name="description"', false)
        ->assertSee('rel="canonical"', false)
        ->assertSee('property="og:type"', false)
        ->assertSee('application/ld+json', false)
        ->assertSee('https://schema.org', false)
        ->assertSee('SEO Clinic', false)
        ->assertSee('hreflang="x-default"', false);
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

test('sitemap includes public marketing and active booking pages with language alternates', function (): void {
    $type = BusinessType::query()->where('slug', 'clinic')->firstOrFail();

    $active = Tenant::query()->create([
        'business_type_id' => $type->id,
        'slug' => 'active-clinic',
        'status' => TenantStatus::Active,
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
        ->assertSee(route('public.booking.canonical.show', $active).'?locale=en', false)
        ->assertSee(route('public.booking.canonical.show', $active).'?locale=ar', false)
        ->assertSee('xmlns:xhtml="http://www.w3.org/1999/xhtml"', false)
        ->assertSee('hreflang="en"', false)
        ->assertSee('hreflang="ar"', false)
        ->assertSee('hreflang="x-default"', false)
        ->assertDontSee(route('public.booking.canonical.show', $inactive).'?locale=en', false)
        ->assertDontSee(route('public.booking.canonical.show', $inactive).'?locale=ar', false);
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

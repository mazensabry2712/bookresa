<?php

use App\Domain\Billing\Models\Plan;
use App\Domain\Platform\Models\PlatformSetting;
use App\Notifications\PublicContactMessageNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Cache::forget('bookresa.platform_settings');
    Cache::forget('bookresa:sitemap:xml:v7');
});
afterEach(function (): void {
    Cache::forget('bookresa.platform_settings');
    Cache::forget('bookresa:sitemap:xml:v7');
});

test('public product and company pages render in English and Arabic', function (): void {
    $this->get(route('about'))
        ->assertOk()
        ->assertSee('About BookResa')
        ->assertSee('One system for customer bookings and staff schedules.')
        ->assertDontSee('br-hero-art', false)
        ->assertDontSee('br-art-floating-note', false);
    $this->get(route('features'))
        ->assertOk()
        ->assertSee('Bookings, services and staff schedules in one place.')
        ->assertSee('What your team can manage in BookResa.')
        ->assertSee('How a booking moves from request to follow-up.')
        ->assertDontSee('br-art-dashboard', false);
    $this->get(route('solutions'))
        ->assertOk()
        ->assertSee('Online booking for clinics, salons and barbers.')
        ->assertSee('What to configure before taking bookings.')
        ->assertDontSee('br-art-calendar', false)
        ->assertDontSee('br-industry-orbit', false);
    $this->get(route('about').'?locale=ar')
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('نظام واحد لإدارة حجوزات العملاء وجداول الفريق.')
        ->assertDontSee('br-art-window', false);
    $this->get(route('features').'?locale=ar')
        ->assertOk()
        ->assertSee('الحجوزات والخدمات وجداول الفريق في مكان واحد.')
        ->assertSee('ما الذي يديره فريقك داخل BookResa؟')
        ->assertSee('كيف ينتقل الحجز من الطلب إلى المتابعة؟')
        ->assertDontSee('br-art-dashboard', false);
    $this->get(route('solutions').'?locale=ar')
        ->assertOk()
        ->assertSee('حجز إلكتروني للعيادات والصالونات والحلاقين.')
        ->assertSee('ما الذي تجهزه قبل استقبال الحجوزات؟')
        ->assertDontSee('br-art-calendar', false)
        ->assertDontSee('br-industry-orbit', false);
});

test('public pricing keeps legacy plans private while the industry catalog is unpublished', function (): void {
    Plan::query()->create([
        'name' => ['en' => 'Starter', 'ar' => 'البداية'],
        'description' => ['en' => 'A retired legacy plan.', 'ar' => 'خطة قديمة متوقفة.'],
        'price_minor' => 19900,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'included_customer_limit' => 200,
        'additional_customer_price_minor' => 0,
        'trial_days' => 14,
        'is_active' => true,
    ]);
    Plan::query()->create([
        'name' => ['en' => 'Hidden plan', 'ar' => 'خطة مخفية'],
        'price_minor' => 9900,
        'currency' => 'EGP',
        'billing_period' => 'monthly',
        'included_customer_limit' => 50,
        'additional_customer_price_minor' => 0,
        'trial_days' => 0,
        'is_active' => false,
    ]);

    $this->get(route('pricing'))
        ->assertOk()
        ->assertSee('A workspace priced around the way your business works.')
        ->assertSee('Public self-serve pricing is not available yet.')
        ->assertSee('Talk to our team')
        ->assertDontSee('Starter')
        ->assertDontSee('Hidden plan')
        ->assertDontSee('199.00')
        ->assertDontSee('99.00')
        ->assertSee('name="robots" content="noindex,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1"', false)
        ->assertDontSee('name="robots" content="index,follow', false);

    $this->get(route('pricing').'?locale=ar')
        ->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('اشتراك يتشكل حسب طريقة عمل نشاطك.')
        ->assertSee('كتالوج الأسعار المباشر لم يُنشر بعد.')
        ->assertDontSee('البداية')
        ->assertSee('name="robots" content="noindex,follow,max-image-preview:large,max-snippet:-1,max-video-preview:-1"', false);

    $this->get(route('sitemap'))
        ->assertOk()
        ->assertDontSee(route('pricing').'?locale=en', false)
        ->assertDontSee(route('pricing').'?locale=ar', false);
});

test('internal trial plan alone does not publish the pricing page in the sitemap', function (): void {
    $this->get(route('pricing'))
        ->assertOk()
        ->assertSee('Public self-serve pricing is not available yet.');

    $this->get(route('sitemap'))
        ->assertOk()
        ->assertDontSee(route('pricing').'?locale=en', false)
        ->assertDontSee(route('pricing').'?locale=ar', false);
});

test('contact form sends a validated message to the configured support inbox', function (): void {
    PlatformSetting::query()->create(['key' => 'support_email', 'value' => 'support@bookresa.test']);
    Cache::forget('bookresa.platform_settings');
    Notification::fake();

    $this->get(route('contact'))
        ->assertOk()
        ->assertSee('Send a message to the team')
        ->assertSee('For current BookResa customers')
        ->assertSee('Need help with your workspace?')
        ->assertSee('contact-message', false)
        ->assertDontSee('br-art-conversation', false)
        ->assertDontSee('br-contact-aside-icon', false)
        ->assertDontSee('br-contact-aside-note', false);
    $this->post(route('contact.store'), [
        'name' => 'Alex Morgan',
        'email' => 'alex@example.test',
        'subject' => 'Workspace onboarding question',
        'message' => 'I would like to understand how to set up a workspace for my service business.',
        'website' => '',
    ])->assertRedirect(route('contact'))->assertSessionHas('status', __('public.contact.success'));

    Notification::assertSentOnDemand(
        PublicContactMessageNotification::class,
        fn ($notification, array $channels, $notifiable): bool => in_array('mail', $channels, true)
            && ($notifiable->routes['mail'] ?? null) === 'support@bookresa.test',
    );
});

test('contact form validates required details and does not send invalid messages', function (): void {
    Notification::fake();

    $this->from(route('contact'))->post(route('contact.store'), [
        'name' => '', 'email' => 'not-an-email', 'subject' => 'abc', 'message' => 'short',
    ])->assertRedirect(route('contact'))->assertSessionHasErrors(['name', 'email', 'subject', 'message']);

    Notification::assertNothingSent();
});

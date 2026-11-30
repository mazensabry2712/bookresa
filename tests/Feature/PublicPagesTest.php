<?php

use App\Domain\Platform\Models\PlatformSetting;
use App\Notifications\PublicContactMessageNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

beforeEach(fn () => Cache::forget('bookresa.platform_settings'));
afterEach(fn () => Cache::forget('bookresa.platform_settings'));

test('public product and company pages render in English and Arabic', function (): void {
    $this->get(route('about'))->assertOk()->assertSee('About BookResa')->assertSee('A clearer way to run a business built around appointments.');
    $this->get(route('features'))->assertOk()->assertSee('The tools around every appointment, working together.');
    $this->get(route('solutions'))->assertOk()->assertSee('Designed for businesses where time matters.');
    $this->get(route('about').'?locale=ar')->assertOk()->assertSee('dir="rtl"', false)->assertSee('طريقة أوضح لإدارة نشاط يعتمد على المواعيد.');
    $this->get(route('features').'?locale=ar')->assertOk()->assertSee('كل الأدوات المرتبطة بالموعد تعمل معًا.');
    $this->get(route('solutions').'?locale=ar')->assertOk()->assertSee('مصمم للأنشطة التي يكون فيها الوقت مهمًا.');
});

test('contact form sends a validated message to the configured support inbox', function (): void {
    PlatformSetting::query()->create(['key' => 'support_email', 'value' => 'support@bookresa.test']);
    Cache::forget('bookresa.platform_settings');
    Notification::fake();

    $this->get(route('contact'))->assertOk()->assertSee('Send us a message')->assertSee('contact-message', false);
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

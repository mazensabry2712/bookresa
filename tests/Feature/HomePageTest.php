<?php

test('public home page renders the BookResa product home', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('BookResa')
        ->assertSee('br-marketing', false)
        ->assertSee('br-hero-grid', false)
        ->assertSee('br-window', false)
        ->assertSee('br-workflow-grid', false)
        ->assertSee('br-features-grid', false)
        ->assertSee('br-booking-preview', false)
        ->assertSee('br-trust-list', false)
        ->assertDontSee('app.home_ui.preview_price')
        ->assertSee('Selected')
        ->assertSee('Start free')
        ->assertSee('Online appointment booking, organised around your business.')
        ->assertSee('Customer booking')
        ->assertSee('Set up the basics. Then get on with the day.')
        ->assertSee('A booking system your team can actually work from.')
        ->assertSee('Made for service businesses')
        ->assertSee('Make booking simple from the customer side too.')
        ->assertSee('Common questions about BookResa.')
        ->assertSee('The important controls stay where your team needs them.')
        ->assertSee('/logo.png')
        ->assertSee('/logodark.png')
        ->assertSee('lg:hidden')
        ->assertSee('sticky top-0 z-50', false)
        ->assertSee('scroll-pt-20', false)
        ->assertDontSee('The PHP Framework for Web Artisans');
});

test('public home page supports Arabic navigation and copy', function (): void {
    $this->get(route('home').'?locale=ar')
        ->assertOk()
        ->assertSee('lang="ar"', false)
        ->assertSee('dir="rtl"', false)
        ->assertSee('نظام حجز مواعيد ينظم نشاطك وفريق عملك.')
        ->assertSee('حجز العميل')
        ->assertSee('اجعل الحجز بسيطًا من جهة العميل أيضًا.')
        ->assertSee('أهم الأسئلة عن BookResa.')
        ->assertSee('br-hero-grid', false)
        ->assertSee('br-booking-preview', false);
});

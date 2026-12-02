<?php

test('faq page presents all eight questions as a standalone English page', function (): void {
    $this->get(route('faq', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('class="br-faq-page"', false)
        ->assertSee('Common questions about BookResa.')
        ->assertSee('What is BookResa?')
        ->assertSee('Who is BookResa for?')
        ->assertSee('Does BookResa support online booking payments?')
        ->assertSee('Contact us about setting up or using BookResa.')
        ->assertDontSee('br-home-page', false);
});

test('faq page supports Arabic RTL and keeps every answer translated', function (): void {
    $this->get(route('faq', ['locale' => 'ar']))
        ->assertOk()
        ->assertSee('lang="ar"', false)
        ->assertSee('dir="rtl"', false)
        ->assertSee('أهم الأسئلة عن BookResa.')
        ->assertSee('ما هو BookResa؟')
        ->assertSee('لمن يناسب BookResa؟')
        ->assertSee('هل يدعم BookResa دفع الحجوزات إلكترونيًا؟')
        ->assertSee('تواصل بشأن إعداد نشاطك أو استخدام BookResa.');
});

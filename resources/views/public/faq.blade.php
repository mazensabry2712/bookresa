@extends('layouts.public')

@php
    $faqs = collect(range(1, 8))
        ->map(fn (int $number): array => [
            'question' => __("app.home_ui.faq_q{$number}"),
            'answer' => __("app.home_ui.faq_a{$number}"),
        ])
        ->all();
@endphp

@section('seo_title', __('app.home_ui.faq_title').' | BookResa')
@section('seo_description', __('app.home_ui.faq_description'))

@push('styles')
<style>
    .br-faq-page {
        --faq-bg: #f6f7fa;
        --faq-surface: #ffffff;
        --faq-ink: #17233d;
        --faq-muted: #69758a;
        --faq-line: rgba(23, 35, 61, .12);
        --faq-accent: #6258e8;
        background: var(--faq-bg);
        color: var(--faq-ink);
        overflow: clip;
    }

    .dark .br-faq-page {
        --faq-bg: #0b1220;
        --faq-surface: #111d32;
        --faq-ink: #f3f6fc;
        --faq-muted: #a4b0c4;
        --faq-line: rgba(226, 232, 240, .13);
        --faq-accent: #a5a1ff;
    }

    .br-faq-page,
    .br-faq-page * {
        box-sizing: border-box;
    }

    .br-faq-container {
        width: min(100% - 48px, 1180px);
        margin-inline: auto;
    }

    .br-faq-hero {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        border-bottom: 1px solid var(--faq-line);
        background:
            radial-gradient(ellipse at 12% 8%, rgba(98, 88, 232, .13), transparent 34%),
            radial-gradient(ellipse at 86% 100%, rgba(21, 155, 123, .08), transparent 28%),
            linear-gradient(135deg, #fbfcff 0%, #f2f4fa 100%);
    }

    .dark .br-faq-hero {
        background:
            radial-gradient(ellipse at 12% 8%, rgba(112, 103, 255, .18), transparent 34%),
            radial-gradient(ellipse at 86% 100%, rgba(21, 155, 123, .08), transparent 28%),
            linear-gradient(135deg, #101a2d 0%, #0d1728 100%);
    }

    .br-faq-hero::after {
        position: absolute;
        z-index: -1;
        inset-block-start: -245px;
        inset-inline-end: -105px;
        width: 480px;
        height: 480px;
        border: 1px solid rgba(98, 88, 232, .12);
        border-radius: 50%;
        box-shadow: 0 0 0 42px rgba(98, 88, 232, .025), 0 0 0 84px rgba(98, 88, 232, .018);
        content: "";
        pointer-events: none;
    }

    .br-faq-hero-inner {
        position: relative;
        display: grid;
        grid-template-columns: minmax(0, 1fr) 252px;
        align-items: end;
        gap: clamp(32px, 6vw, 76px);
        padding-block: clamp(66px, 8vw, 112px) clamp(58px, 6vw, 82px);
    }

    .br-faq-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        border: 1px solid rgba(98, 88, 232, .18);
        border-radius: 999px;
        padding: 8px 13px;
        color: var(--faq-accent);
        font-size: 11px;
        font-weight: 750;
        letter-spacing: .02em;
    }

    .br-faq-eyebrow-mark {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: var(--faq-accent);
        box-shadow: 0 0 0 4px rgba(98, 88, 232, .09);
    }

    .br-faq-title {
        max-width: 850px;
        margin: 23px 0 16px;
        color: var(--faq-ink);
        font-size: clamp(36px, 5.2vw, 62px);
        font-weight: 800;
        letter-spacing: -.045em;
        line-height: 1.16;
    }

    [dir="rtl"] .br-faq-title {
        letter-spacing: 0;
        line-height: 1.42;
    }

    .br-faq-lead {
        max-width: 680px;
        color: var(--faq-muted);
        font-size: 15px;
        line-height: 1.95;
    }

    .br-faq-summary-card {
        display: flex;
        align-items: center;
        gap: 17px;
        min-height: 142px;
        border: 1px solid rgba(23, 35, 61, .09);
        border-radius: 17px;
        padding: 23px;
        background: rgba(255, 255, 255, .82);
        box-shadow: 0 18px 50px rgba(23, 35, 61, .055);
        backdrop-filter: blur(12px);
    }

    .dark .br-faq-summary-card {
        border-color: var(--faq-line);
        background: rgba(17, 29, 50, .78);
        box-shadow: 0 18px 50px rgba(0, 0, 0, .18);
    }

    .br-faq-summary-mark {
        display: grid;
        width: 45px;
        height: 45px;
        flex: 0 0 45px;
        place-items: center;
        border: 1px solid var(--faq-line);
        border-radius: 12px;
        background: var(--faq-surface);
    }

    .br-faq-summary-mark img {
        width: 25px;
        height: 25px;
        object-fit: contain;
    }

    .br-faq-summary-count {
        display: grid;
        gap: 3px;
    }

    .br-faq-summary-count strong {
        color: var(--faq-ink);
        font-size: 35px;
        font-weight: 800;
        letter-spacing: -.05em;
        line-height: 1;
    }

    .br-faq-summary-count span {
        color: var(--faq-muted);
        font-size: 11px;
        font-weight: 650;
    }

    .br-faq-main {
        padding-block: clamp(52px, 7vw, 88px) clamp(76px, 9vw, 112px);
    }

    .br-faq-section-label {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-bottom: 25px;
        color: var(--faq-muted);
        font-size: 11px;
        font-weight: 700;
        letter-spacing: .06em;
    }

    .br-faq-section-label::before {
        width: 22px;
        height: 1px;
        background: var(--faq-accent);
        content: "";
    }

    .br-faq-layout {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 300px;
        align-items: start;
        gap: clamp(36px, 6vw, 76px);
    }

    .br-faq-list {
        border-top: 1px solid var(--faq-line);
    }

    .br-faq-item {
        border-bottom: 1px solid var(--faq-line);
    }

    .br-faq-item summary {
        display: grid;
        grid-template-columns: 34px minmax(0, 1fr) 32px;
        align-items: center;
        gap: 16px;
        min-height: 82px;
        cursor: pointer;
        list-style: none;
        color: var(--faq-ink);
    }

    .br-faq-item summary::-webkit-details-marker {
        display: none;
    }

    .br-faq-index {
        color: var(--faq-accent);
        font-size: 11px;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
    }

    .br-faq-question {
        font-size: 15px;
        font-weight: 750;
        line-height: 1.75;
    }

    .br-faq-toggle {
        position: relative;
        display: grid;
        width: 30px;
        height: 30px;
        place-items: center;
        border: 1px solid var(--faq-line);
        border-radius: 50%;
        color: var(--faq-accent);
        transition: background .2s ease, border-color .2s ease;
    }

    .br-faq-toggle::before,
    .br-faq-toggle::after {
        position: absolute;
        width: 10px;
        height: 1px;
        border-radius: 2px;
        background: currentColor;
        content: "";
        transition: transform .2s ease, opacity .2s ease;
    }

    .br-faq-toggle::after {
        transform: rotate(90deg);
    }

    .br-faq-item[open] .br-faq-toggle {
        border-color: rgba(98, 88, 232, .3);
        background: rgba(98, 88, 232, .08);
    }

    .br-faq-item[open] .br-faq-toggle::after {
        transform: rotate(0);
        opacity: 0;
    }

    .br-faq-answer {
        padding: 0 48px 24px;
    }

    [dir="rtl"] .br-faq-answer {
        padding-inline: 48px;
    }

    .br-faq-answer p {
        max-width: 720px;
        color: var(--faq-muted);
        font-size: 13px;
        line-height: 2;
    }

    .br-faq-support {
        position: sticky;
        inset-block-start: 112px;
        border: 1px solid rgba(255, 255, 255, .1);
        border-radius: 17px;
        padding: 29px;
        background: #17263f;
        color: #fff;
        box-shadow: 0 18px 48px rgba(18, 30, 52, .12);
    }

    .br-faq-support-kicker {
        color: #b8b5ff;
        font-size: 11px;
        font-weight: 750;
    }

    .br-faq-support h2 {
        margin-top: 17px;
        color: #fff;
        font-size: 23px;
        font-weight: 800;
        line-height: 1.55;
    }

    .br-faq-support p {
        margin-top: 11px;
        color: rgba(255, 255, 255, .72);
        font-size: 12px;
        line-height: 1.95;
    }

    .br-faq-support-link {
        display: inline-flex;
        min-height: 45px;
        align-items: center;
        justify-content: center;
        gap: 10px;
        margin-top: 24px;
        border: 1px solid rgba(255, 255, 255, .25);
        border-radius: 9px;
        padding-inline: 16px;
        color: #fff;
        font-size: 12px;
        font-weight: 750;
        text-decoration: none;
        transition: border-color .18s ease, background .18s ease;
    }

    .br-faq-support-link:hover {
        border-color: rgba(255, 255, 255, .55);
        background: rgba(255, 255, 255, .08);
    }

    .br-faq-support-link svg {
        width: 15px;
        height: 15px;
    }

    [dir="rtl"] .br-faq-support-link svg {
        transform: scaleX(-1);
    }

    @media (max-width: 850px) {
        .br-faq-hero-inner {
            grid-template-columns: minmax(0, 1fr);
            gap: 30px;
        }

        .br-faq-summary-card {
            width: fit-content;
            min-width: 220px;
            min-height: 90px;
        }

        .br-faq-layout {
            grid-template-columns: minmax(0, 1fr);
        }

        .br-faq-support {
            position: static;
        }
    }

    @media (max-width: 560px) {
        .br-faq-container {
            width: min(100% - 32px, 1180px);
        }

        .br-faq-hero-inner {
            padding-block: 52px 45px;
        }

        .br-faq-title {
            margin-top: 20px;
            font-size: clamp(35px, 10vw, 44px);
        }

        .br-faq-lead {
            font-size: 13px;
        }

        .br-faq-main {
            padding-block: 45px 70px;
        }

        .br-faq-item summary {
            grid-template-columns: 27px minmax(0, 1fr) 29px;
            gap: 10px;
            min-height: 75px;
        }

        .br-faq-question {
            font-size: 13px;
        }

        .br-faq-answer {
            padding-inline: 37px;
            padding-bottom: 21px;
        }

        .br-faq-answer p {
            font-size: 12px;
        }

        .br-faq-support {
            padding: 24px;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .br-faq-page *,
        .br-faq-page *::before,
        .br-faq-page *::after {
            transition-duration: .01ms !important;
            scroll-behavior: auto !important;
        }
    }
</style>
@endpush

@section('content')
<main class="br-faq-page">
    <section class="br-faq-hero" aria-labelledby="br-faq-title">
        <div class="br-faq-container br-faq-hero-inner">
            <div>
                <p class="br-faq-eyebrow">
                    <span class="br-faq-eyebrow-mark" aria-hidden="true"></span>
                    {{ __('app.home_ui.faq_eyebrow') }}
                </p>
                <h1 id="br-faq-title" class="br-faq-title">{{ __('app.home_ui.faq_title') }}</h1>
                <p class="br-faq-lead">{{ __('app.home_ui.faq_description') }}</p>
            </div>

            <div class="br-faq-summary-card" aria-label="{{ __('public.nav.faq') }}">
                <span class="br-faq-summary-mark">
                    <img src="{{ asset('icondark.png') }}" alt="" width="25" height="25">
                </span>
                <span class="br-faq-summary-count">
                    <strong>{{ str_pad((string) count($faqs), 2, '0', STR_PAD_LEFT) }}</strong>
                    <span>{{ __('public.nav.faq') }}</span>
                </span>
            </div>
        </div>
    </section>

    <section class="br-faq-main">
        <div class="br-faq-container">
            <p class="br-faq-section-label">BookResa <span aria-hidden="true">/</span> {{ __('public.nav.faq') }}</p>

            <div class="br-faq-layout">
                <div class="br-faq-list" aria-label="{{ __('public.nav.faq') }}">
                    @foreach ($faqs as $index => $faq)
                        <details class="br-faq-item" {{ $index === 0 ? 'open' : '' }}>
                            <summary>
                                <span class="br-faq-index">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                                <span class="br-faq-question">{{ $faq['question'] }}</span>
                                <span class="br-faq-toggle" aria-hidden="true"></span>
                            </summary>
                            <div class="br-faq-answer">
                                <p>{{ $faq['answer'] }}</p>
                            </div>
                        </details>
                    @endforeach
                </div>

                <aside class="br-faq-support">
                    <span class="br-faq-support-kicker">{{ __('public.contact.eyebrow') }}</span>
                    <h2>{{ __('public.contact.title') }}</h2>
                    <p>{{ __('public.contact.lead') }}</p>
                    <a class="br-faq-support-link" href="{{ route('contact', ['locale' => app()->getLocale()]) }}">
                        {{ __('public.nav.contact') }}
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path d="M5 12h14M13 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </a>
                </aside>
            </div>
        </div>
    </section>
</main>
@endsection

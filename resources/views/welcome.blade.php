@extends('layouts.public')

@php
    $isArabic = app()->getLocale() === 'ar';
    $weekdayLabels = $isArabic ? ['ح', 'ن', 'ث', 'ر', 'خ', 'ج', 'س'] : ['S', 'M', 'T', 'W', 'T', 'F', 'S'];
    $stats = [
        [__('app.dashboard_ui.today_bookings'), '12', 'br-stat-indigo'],
        [__('app.dashboard_ui.upcoming_bookings'), '07', 'br-stat-coral'],
        [__('app.dashboard_ui.new_customers'), '04', 'br-stat-green'],
        [__('app.dashboard_ui.open_bookings'), '03', 'br-stat-blue'],
    ];
    $appointments = [
        ['09:00', __('app.home_ui.preview_service_1'), 'A'],
        ['11:30', __('app.home_ui.preview_service_2'), 'M'],
        ['14:00', __('app.home_ui.preview_service_3'), 'S'],
    ];
    $features = [
        [__('app.home_ui.feature_bookings_title'), __('app.home_ui.feature_bookings_text'), 'calendar'],
        [__('app.home_ui.feature_calendar_title'), __('app.home_ui.feature_calendar_text'), 'clock'],
        [__('app.home_ui.feature_services_title'), __('app.home_ui.feature_services_text'), 'spark'],
        [__('app.home_ui.feature_staff_title'), __('app.home_ui.feature_staff_text'), 'users'],
        [__('app.home_ui.feature_customers_title'), __('app.home_ui.feature_customers_text'), 'user'],
        [__('app.home_ui.feature_billing_title'), __('app.home_ui.feature_billing_text'), 'wallet'],
    ];
    $businesses = [
        [__('app.home_ui.business_type_clinics'), __('app.home_ui.business_clinics_text'), 'plus'],
        [__('app.home_ui.business_type_dental'), __('app.home_ui.business_dental_text'), 'tooth'],
        [__('app.home_ui.business_type_salons'), __('app.home_ui.business_salons_text'), 'scissors'],
        [__('app.home_ui.business_type_barbers'), __('app.home_ui.business_barbers_text'), 'razor'],
    ];
    $workflow = [
        [__('app.home_ui.step_1_title'), __('app.home_ui.step_1_text')],
        [__('app.home_ui.step_2_title'), __('app.home_ui.step_2_text')],
        [__('app.home_ui.step_3_title'), __('app.home_ui.step_3_text')],
        [__('app.home_ui.step_4_title'), __('app.home_ui.step_4_text')],
    ];
    $bookingSteps = [
        __('app.home_ui.booking_step_service'),
        __('app.home_ui.booking_step_date'),
        __('app.home_ui.booking_step_time'),
        __('app.home_ui.booking_step_details'),
        __('app.home_ui.booking_step_confirmation'),
    ];
    $faqs = [
        [__('app.home_ui.faq_q1'), __('app.home_ui.faq_a1')],
        [__('app.home_ui.faq_q2'), __('app.home_ui.faq_a2')],
        [__('app.home_ui.faq_q3'), __('app.home_ui.faq_a3')],
        [__('app.home_ui.faq_q4'), __('app.home_ui.faq_a4')],
        [__('app.home_ui.faq_q5'), __('app.home_ui.faq_a5')],
        [__('app.home_ui.faq_q6'), __('app.home_ui.faq_a6')],
        [__('app.home_ui.faq_q7'), __('app.home_ui.faq_a7')],
        [__('app.home_ui.faq_q8'), __('app.home_ui.faq_a8')],
    ];
    $trustItems = [
        __('app.home_ui.trust_auth'),
        __('app.home_ui.trust_roles'),
        __('app.home_ui.trust_payments'),
        __('app.home_ui.trust_booking_controls'),
    ];
@endphp

@push('styles')
<style>
    :root {
        --br-paper: #f6f5f1;
        --br-paper-deep: #efeee8;
        --br-surface: #ffffff;
        --br-surface-soft: #f9f8f5;
        --br-ink: #17233d;
        --br-muted: #69758a;
        --br-line: rgba(23, 35, 61, .12);
        --br-indigo: #6366f1;
        --br-coral: #ff7a66;
        --br-green: #16a37a;
        --br-shadow: 0 24px 70px rgba(18, 30, 52, .10);
    }

    .dark {
        --br-paper: #0b1220;
        --br-paper-deep: #101a2d;
        --br-surface: #111d32;
        --br-surface-soft: #142139;
        --br-ink: #f6f8fc;
        --br-muted: #9aa9bf;
        --br-line: rgba(226, 232, 240, .12);
        --br-shadow: 0 24px 70px rgba(0, 0, 0, .24);
    }

    .br-public-page {
        background: var(--br-paper);
        color: var(--br-ink);
    }

    .br-site-header {
        border-bottom: 1px solid rgba(23, 35, 61, .09);
        background: rgba(249, 248, 244, .88);
        backdrop-filter: blur(18px);
        -webkit-backdrop-filter: blur(18px);
        box-shadow: 0 8px 28px rgba(18, 30, 52, .035);
    }

    .dark .br-site-header {
        border-color: rgba(226, 232, 240, .10);
        background: rgba(10, 17, 31, .88);
        box-shadow: 0 8px 28px rgba(0, 0, 0, .16);
    }

    .br-header-inner {
        width: min(100% - 40px, 1320px);
        min-height: 78px;
        margin-inline: auto;
        display: flex;
        align-items: center;
        gap: 28px;
    }

    .br-site-brand {
        position: relative;
        display: flex;
        width: 164px;
        height: 52px;
        flex: 0 0 auto;
        align-items: center;
        overflow: hidden;
    }

    .br-site-brand img,
    .br-footer-brand img {
        display: block;
        width: 100%;
        height: auto;
    }

    .br-logo-dark { display: none !important; }
    .dark .br-logo-light { display: none !important; }
    .dark .br-logo-dark { display: block !important; }

    .br-primary-nav {
        flex: 1 1 auto;
        align-items: center;
        justify-content: center;
        gap: clamp(16px, 2vw, 30px);
    }

    .br-primary-nav a,
    .br-footer-links a {
        color: #677389;
        font-size: 13px;
        font-weight: 700;
        text-decoration: none;
        transition: color .18s ease;
    }

    .br-primary-nav a:hover,
    .br-footer-links a:hover {
        color: var(--br-indigo);
    }

    .dark .br-primary-nav a,
    .dark .br-footer-links a {
        color: #aab6c9;
    }

    .dark .br-primary-nav a:hover,
    .dark .br-footer-links a:hover {
        color: #a5a7ff;
    }

    .br-header-actions {
        align-items: center;
        gap: 12px;
        flex: 0 0 auto;
    }

    .br-login-link {
        padding: 10px 4px;
        color: var(--br-ink);
        font-size: 13px;
        font-weight: 800;
        text-decoration: none;
    }

    .br-login-link:hover { color: var(--br-indigo); }

    .br-header-cta,
    .br-button-primary {
        display: inline-flex;
        min-height: 46px;
        align-items: center;
        justify-content: center;
        gap: 10px;
        border: 1px solid #182541;
        border-radius: 999px;
        padding: 0 21px;
        background: #182541;
        color: #fff !important;
        box-shadow: 0 8px 18px rgba(17, 30, 52, .14);
        font-size: 13px;
        font-weight: 800;
        text-decoration: none;
        transition: transform .2s ease, box-shadow .2s ease, background .2s ease;
    }

    .br-header-cta:hover,
    .br-button-primary:hover {
        transform: translateY(-2px);
        background: #26385d;
        box-shadow: 0 14px 28px rgba(17, 30, 52, .20);
    }

    .br-button-light {
        display: inline-flex;
        min-height: 46px;
        align-items: center;
        justify-content: center;
        gap: 10px;
        border: 1px solid rgba(255,255,255,.28);
        border-radius: 999px;
        padding: 0 21px;
        background: rgba(255,255,255,.055);
        color: #fff !important;
        font-size: 13px;
        font-weight: 800;
        text-decoration: none;
        transition: background .2s ease, border-color .2s ease, transform .2s ease;
    }

    .br-button-light:hover {
        transform: translateY(-2px);
        border-color: rgba(255,255,255,.55);
        background: rgba(255,255,255,.12);
    }

    .br-mobile-toggle {
        width: 44px;
        height: 44px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border: 1px solid var(--br-line);
        border-radius: 50%;
        background: var(--br-surface);
        color: var(--br-ink);
    }

    .br-mobile-toggle svg { width: 20px; height: 20px; }

    .br-mobile-menu {
        border-top: 1px solid var(--br-line);
        background: var(--br-paper);
        box-shadow: 0 18px 28px rgba(18, 30, 52, .08);
    }

    .br-mobile-menu:not(.hidden) { display: block; }

    .br-mobile-menu-inner {
        width: min(100% - 36px, 1320px);
        margin-inline: auto;
        padding-block: 18px 22px;
    }

    .br-mobile-nav { display: grid; gap: 4px; }

    .br-mobile-nav a {
        border-radius: 12px;
        padding: 13px 14px;
        color: var(--br-ink);
        font-size: 14px;
        font-weight: 700;
        text-decoration: none;
    }

    .br-mobile-nav a:hover { background: var(--br-surface-soft); }

    .br-mobile-menu-bottom {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        margin-top: 16px;
        border-top: 1px solid var(--br-line);
        padding-top: 16px;
    }

    .br-mobile-account-actions { display: flex; flex-wrap: wrap; gap: 10px; margin-inline-start: auto; }

    .br-mobile-login {
        display: inline-flex;
        min-height: 44px;
        align-items: center;
        padding-inline: 14px;
        color: var(--br-ink);
        font-size: 13px;
        font-weight: 800;
        text-decoration: none;
    }

    .br-site-footer {
        border-top: 1px solid var(--br-line);
        background: var(--br-paper);
    }

    .br-footer-main,
    .br-footer-bottom {
        width: min(100% - 40px, 1320px);
        margin-inline: auto;
    }

    .br-footer-main {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 34px;
        padding-block: 42px;
    }

    .br-footer-brand-block { max-width: 330px; }

    .br-footer-brand {
        display: inline-flex;
        width: 142px;
        height: 40px;
        align-items: center;
        overflow: hidden;
    }

    .br-footer-brand-block p {
        margin-top: 8px;
        color: var(--br-muted);
        font-size: 12px;
        line-height: 1.8;
    }

    .br-footer-links {
        display: flex;
        flex-wrap: wrap;
        gap: 20px;
    }

    .br-footer-bottom {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 16px;
        border-top: 1px solid var(--br-line);
        padding-block: 17px;
        color: var(--br-muted);
        font-size: 11px;
        line-height: 1.7;
    }

    .br-footer-note { color: var(--br-indigo); font-weight: 700; }

    .br-marketing {
        overflow: clip;
        background: var(--br-paper);
        color: var(--br-ink);
        font-family: var(--font-sans), "Noto Sans Arabic", Tahoma, sans-serif;
    }

    .br-marketing * { box-sizing: border-box; }

    .br-container {
        width: min(100% - 48px, 1280px);
        margin-inline: auto;
    }

    .br-hero {
        position: relative;
        isolation: isolate;
        overflow: hidden;
        background:
            radial-gradient(ellipse at 78% 18%, rgba(99, 102, 241, .30), transparent 32%),
            radial-gradient(ellipse at 10% 100%, rgba(255, 122, 102, .12), transparent 28%),
            #101b31;
        color: #fff;
    }

    .br-hero::before {
        position: absolute;
        z-index: -1;
        inset: 0;
        background-image:
            linear-gradient(rgba(255,255,255,.035) 1px, transparent 1px),
            linear-gradient(90deg, rgba(255,255,255,.035) 1px, transparent 1px);
        background-size: 58px 58px;
        content: "";
        opacity: .45;
        mask-image: linear-gradient(to bottom, black, transparent 88%);
    }

    .br-hero::after {
        position: absolute;
        z-index: -1;
        top: -340px;
        inset-inline-end: -220px;
        width: 760px;
        height: 760px;
        border: 1px solid rgba(255,255,255,.075);
        border-radius: 50%;
        box-shadow: 0 0 0 70px rgba(255,255,255,.018), 0 0 0 140px rgba(255,255,255,.014), 0 0 0 210px rgba(255,255,255,.010);
        content: "";
    }

    .br-hero-grid {
        position: relative;
        display: grid;
        grid-template-columns: minmax(0, .88fr) minmax(0, 1.12fr);
        align-items: center;
        gap: clamp(38px, 6vw, 90px);
        padding-block: clamp(76px, 9vw, 128px) 88px;
    }

    .br-hero-copy { position: relative; z-index: 2; max-width: 590px; }

    .br-eyebrow {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        color: #aeb8d0;
        font-size: 11px;
        font-weight: 800;
        letter-spacing: .12em;
        line-height: 1.7;
        text-transform: uppercase;
    }

    .br-eyebrow-dot {
        width: 8px;
        height: 8px;
        flex: 0 0 auto;
        border-radius: 50%;
        background: var(--br-coral);
        box-shadow: 0 0 0 5px rgba(255,122,102,.14), 0 0 18px rgba(255,122,102,.42);
    }

    .br-hero h1 {
        max-width: 650px;
        margin: 26px 0 0;
        color: #fff;
        font-size: clamp(42px, 5.4vw, 76px);
        font-weight: 800;
        letter-spacing: -.055em;
        line-height: 1.035;
        text-wrap: balance;
    }

    [dir="rtl"] .br-hero h1 { letter-spacing: -.025em; line-height: 1.22; }

    .br-hero-description {
        max-width: 525px;
        margin-top: 24px;
        color: #b8c3d6;
        font-size: clamp(15px, 1.3vw, 17px);
        line-height: 1.95;
    }

    .br-hero-actions { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; margin-top: 34px; }

    .br-hero-proof {
        display: flex;
        flex-wrap: wrap;
        gap: 18px 25px;
        margin-top: 39px;
        padding-top: 23px;
        border-top: 1px solid rgba(255,255,255,.13);
    }

    .br-proof-item { display: flex; align-items: center; gap: 9px; color: #c5cede; font-size: 11px; font-weight: 700; }
    .br-proof-check {
        display: inline-flex;
        width: 19px;
        height: 19px;
        align-items: center;
        justify-content: center;
        border: 1px solid rgba(160, 171, 255, .42);
        border-radius: 50%;
        color: #b8b8ff;
        font-size: 11px;
        line-height: 1;
    }

    .br-hero-stage { position: relative; min-width: 0; padding: 18px 0 38px; }

    .br-window {
        position: relative;
        overflow: hidden;
        border: 1px solid rgba(255,255,255,.18);
        border-radius: 22px;
        background: #fbfcff;
        box-shadow: 0 38px 100px rgba(0,0,0,.35), 0 8px 24px rgba(0,0,0,.14);
        color: #18233b;
        transform: perspective(1300px) rotateY(-5deg) rotateX(2deg);
        transform-origin: center;
    }

    [dir="rtl"] .br-window { transform: perspective(1300px) rotateY(5deg) rotateX(2deg); }

    .br-window-topbar {
        min-height: 54px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        border-bottom: 1px solid #e9edf4;
        padding: 0 18px;
        background: #fff;
    }

    .br-window-brand { display: flex; align-items: center; gap: 9px; font-size: 11px; font-weight: 900; color: #1a2742; }
    .br-window-mark {
        display: inline-flex;
        width: 25px;
        height: 25px;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        background: #1e2a44;
        color: #fff;
        font-size: 11px;
        font-weight: 900;
    }

    .br-window-live { display: inline-flex; align-items: center; gap: 6px; color: #7d8797; font-size: 9px; font-weight: 800; }
    .br-window-live::before { width: 6px; height: 6px; border-radius: 50%; background: #22b78a; content: ""; }

    .br-window-body { display: grid; grid-template-columns: 126px minmax(0, 1fr); min-height: 380px; }

    .br-window-sidebar {
        border-inline-end: 1px solid #edf0f5;
        padding: 18px 11px;
        background: #f6f7fb;
    }

    .br-window-side-label { margin: 0 0 13px; padding-inline: 8px; color: #a0a9b8; font-size: 8px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
    .br-window-side-link {
        display: flex;
        align-items: center;
        gap: 8px;
        margin-bottom: 4px;
        border-radius: 8px;
        padding: 9px 8px;
        color: #7a8496;
        font-size: 9px;
        font-weight: 800;
    }

    .br-window-side-link.is-active { background: #ececff; color: #5f60db; }
    .br-window-side-icon { width: 14px; height: 14px; display: inline-flex; align-items: center; justify-content: center; font-size: 12px; }
    .br-window-content { min-width: 0; padding: 21px 19px; background: #fff; }
    .br-window-title-row { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; }
    .br-window-title { color: #1b2740; font-size: 15px; font-weight: 900; letter-spacing: -.03em; }
    .br-window-subtitle { margin-top: 4px; color: #929bad; font-size: 9px; }
    .br-window-date { border: 1px solid #e9edf4; border-radius: 8px; padding: 7px 9px; color: #69758b; font-size: 8px; font-weight: 800; }
    .br-window-stats { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin-top: 20px; }
    .br-window-stat { min-width: 0; border: 1px solid #edf0f5; border-radius: 10px; padding: 10px 9px; background: #fff; }
    .br-window-stat-label { display: block; min-height: 24px; color: #8993a5; font-size: 8px; font-weight: 700; line-height: 1.5; }
    .br-window-stat-value { display: block; margin-top: 5px; color: #1b2740; font-size: 21px; font-weight: 900; letter-spacing: -.06em; }
    .br-stat-indigo .br-window-stat-value { color: #6565e9; }
    .br-stat-coral .br-window-stat-value { color: #e98270; }
    .br-stat-green .br-window-stat-value { color: #159c7b; }
    .br-stat-blue .br-window-stat-value { color: #4389ca; }
    .br-window-agenda { margin-top: 16px; overflow: hidden; border: 1px solid #edf0f5; border-radius: 11px; }
    .br-window-agenda-head { display: flex; justify-content: space-between; gap: 12px; border-bottom: 1px solid #edf0f5; padding: 11px 13px; color: #27334c; font-size: 9px; font-weight: 900; }
    .br-window-agenda-head span:last-child { color: #8b95a7; font-weight: 700; }
    .br-agenda-row { display: flex; align-items: center; gap: 9px; min-width: 0; border-bottom: 1px solid #f0f2f6; padding: 10px 12px; }
    .br-agenda-row:last-child { border-bottom: 0; }
    .br-agenda-time { width: 37px; flex: 0 0 auto; color: #6565e9; font-size: 9px; font-weight: 900; }
    .br-agenda-avatar { display: inline-flex; width: 25px; height: 25px; flex: 0 0 auto; align-items: center; justify-content: center; border-radius: 50%; background: #f0efff; color: #6663cf; font-size: 9px; font-weight: 900; }
    .br-agenda-name { min-width: 0; overflow: hidden; color: #35415a; font-size: 9px; font-weight: 800; text-overflow: ellipsis; white-space: nowrap; }
    .br-agenda-status { margin-inline-start: auto; flex: 0 0 auto; color: #139775; font-size: 8px; font-weight: 800; }
    .br-window-chart { display: flex; align-items: flex-end; justify-content: space-between; gap: 8px; height: 54px; margin-top: 14px; border-top: 1px solid #f0f2f6; padding: 12px 8px 0; }
    .br-window-chart span { width: 100%; max-width: 26px; border-radius: 4px 4px 1px 1px; background: linear-gradient(180deg,#9292ff,#d7d8ff); }
    .br-window-chart span:nth-child(1) { height: 32%; }
    .br-window-chart span:nth-child(2) { height: 55%; }
    .br-window-chart span:nth-child(3) { height: 43%; }
    .br-window-chart span:nth-child(4) { height: 76%; }
    .br-window-chart span:nth-child(5) { height: 61%; }
    .br-window-chart span:nth-child(6) { height: 92%; background: linear-gradient(180deg,#ff9b86,#ffd0c7); }
    .br-window-chart span:nth-child(7) { height: 69%; }
    .br-floating-card {
        position: absolute;
        z-index: 2;
        inset-inline-start: -30px;
        bottom: 4px;
        display: flex;
        align-items: center;
        gap: 12px;
        border: 1px solid rgba(255,255,255,.65);
        border-radius: 15px;
        padding: 12px 16px;
        background: rgba(255,255,255,.96);
        box-shadow: 0 18px 45px rgba(0,0,0,.24);
        color: #18233b;
    }

    .br-floating-icon { width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; border-radius: 12px; background: #eeedff; color: #6464e7; font-size: 16px; }
    .br-floating-copy strong { display: block; color: #1b2740; font-size: 10px; font-weight: 900; }
    .br-floating-copy small { display: block; margin-top: 3px; color: #8791a3; font-size: 9px; }
    .br-floating-check { margin-inline-start: 8px; color: #15a17b; font-size: 17px; font-weight: 900; }

    .br-hero-bottom {
        position: relative;
        border-top: 1px solid rgba(255,255,255,.10);
        background: rgba(7, 15, 29, .24);
    }

    .br-hero-bottom-inner {
        width: min(100% - 48px, 1280px);
        min-height: 86px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 24px;
        margin-inline: auto;
    }

    .br-hero-bottom-label { color: #8795ad; font-size: 10px; font-weight: 800; letter-spacing: .12em; text-transform: uppercase; }
    .br-hero-bottom-items { display: flex; flex-wrap: wrap; align-items: center; gap: 20px 34px; color: #d9e0eb; font-size: 12px; font-weight: 800; }
    .br-hero-bottom-items span { display: inline-flex; align-items: center; gap: 9px; }
    .br-hero-bottom-items span::before { width: 5px; height: 5px; border-radius: 50%; background: var(--br-coral); content: ""; }

    .br-section { padding-block: clamp(76px, 8vw, 112px); }
    .br-section-heading { max-width: 690px; }
    .br-section-heading.is-centered { margin-inline: auto; text-align: center; }
    .br-section-kicker { display: inline-flex; align-items: center; gap: 9px; color: var(--br-indigo); font-size: 10px; font-weight: 900; letter-spacing: .13em; line-height: 1.6; text-transform: uppercase; }
    .br-section-kicker::before { width: 20px; height: 1px; background: var(--br-coral); content: ""; }
    .br-section-title {
        margin-top: 15px;
        color: var(--br-ink);
        font-size: clamp(30px, 3.9vw, 49px);
        font-weight: 800;
        letter-spacing: -.05em;
        line-height: 1.12;
        text-wrap: balance;
    }

    [dir="rtl"] .br-section-title { letter-spacing: -.02em; line-height: 1.28; }
    .br-section-description { max-width: 610px; margin-top: 17px; color: var(--br-muted); font-size: 15px; line-height: 1.95; }
    .br-section-heading.is-centered .br-section-description { margin-inline: auto; }

    .br-workflow-section { background: var(--br-paper); }
    .br-workflow-grid { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 13px; margin-top: 46px; }
    .br-workflow-card {
        position: relative;
        min-height: 214px;
        overflow: hidden;
        border: 1px solid var(--br-line);
        border-radius: 18px;
        padding: 25px 23px;
        background: var(--br-surface);
        transition: transform .22s ease, box-shadow .22s ease, border-color .22s ease;
    }

    .br-workflow-card:hover { transform: translateY(-5px); border-color: rgba(99,102,241,.4); box-shadow: var(--br-shadow); }
    .br-workflow-number { display: inline-flex; width: 39px; height: 39px; align-items: center; justify-content: center; border: 1px solid rgba(99,102,241,.22); border-radius: 12px; background: rgba(99,102,241,.08); color: var(--br-indigo); font-size: 12px; font-weight: 900; }
    .br-workflow-card h3 { margin-top: 25px; color: var(--br-ink); font-size: 15px; font-weight: 900; line-height: 1.55; }
    .br-workflow-card p { margin-top: 8px; color: var(--br-muted); font-size: 12px; line-height: 1.85; }

    .br-product-section { background: var(--br-surface); }
    .br-product-grid { display: grid; grid-template-columns: minmax(0, .86fr) minmax(0, 1.14fr); align-items: center; gap: clamp(38px, 6vw, 90px); }
    .br-product-copy { max-width: 530px; }
    .br-product-points { display: grid; gap: 14px; margin-top: 28px; }
    .br-product-point { display: flex; align-items: flex-start; gap: 12px; }
    .br-point-check { width: 25px; height: 25px; flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; background: rgba(22,163,122,.10); color: #149b77; font-size: 12px; font-weight: 900; }
    .br-product-point strong { display: block; color: var(--br-ink); font-size: 13px; font-weight: 900; }
    .br-product-point p { margin-top: 3px; color: var(--br-muted); font-size: 12px; line-height: 1.75; }

    .br-dashboard-card {
        position: relative;
        overflow: hidden;
        border: 1px solid var(--br-line);
        border-radius: 21px;
        padding: 18px;
        background: var(--br-surface-soft);
        box-shadow: 0 24px 65px rgba(23,35,61,.09);
    }

    .dark .br-dashboard-card { box-shadow: 0 24px 65px rgba(0,0,0,.22); }
    .br-dashboard-top { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 15px; }
    .br-dashboard-top strong { color: var(--br-ink); font-size: 14px; font-weight: 900; }
    .br-dashboard-top span { border: 1px solid var(--br-line); border-radius: 999px; padding: 6px 10px; color: var(--br-muted); font-size: 9px; font-weight: 800; }
    .br-dashboard-stats { display: grid; grid-template-columns: repeat(4, minmax(0,1fr)); gap: 9px; }
    .br-dashboard-stat { min-width: 0; border: 1px solid var(--br-line); border-radius: 13px; padding: 13px 11px; background: var(--br-surface); }
    .br-dashboard-stat small { display: block; min-height: 28px; color: var(--br-muted); font-size: 9px; font-weight: 700; line-height: 1.5; }
    .br-dashboard-stat strong { display: block; margin-top: 8px; color: var(--br-ink); font-size: 24px; font-weight: 900; letter-spacing: -.05em; }
    .br-dashboard-agenda { margin-top: 12px; overflow: hidden; border: 1px solid var(--br-line); border-radius: 14px; background: var(--br-surface); }
    .br-dashboard-agenda-title { display: flex; justify-content: space-between; gap: 12px; border-bottom: 1px solid var(--br-line); padding: 13px 15px; color: var(--br-ink); font-size: 11px; font-weight: 900; }
    .br-dashboard-agenda-title span:last-child { color: var(--br-muted); font-size: 9px; }
    .br-dashboard-appointment { display: flex; align-items: center; gap: 10px; border-bottom: 1px solid var(--br-line); padding: 12px 15px; }
    .br-dashboard-appointment:last-child { border: 0; }
    .br-dashboard-time { width: 42px; flex: 0 0 auto; color: var(--br-indigo); font-size: 10px; font-weight: 900; }
    .br-dashboard-avatar { display: inline-flex; width: 30px; height: 30px; flex: 0 0 auto; align-items: center; justify-content: center; border-radius: 50%; background: rgba(99,102,241,.10); color: var(--br-indigo); font-size: 10px; font-weight: 900; }
    .br-dashboard-name { min-width: 0; overflow: hidden; color: var(--br-ink); font-size: 10px; font-weight: 800; text-overflow: ellipsis; white-space: nowrap; }
    .br-dashboard-status { margin-inline-start: auto; flex: 0 0 auto; border-radius: 999px; padding: 5px 8px; background: rgba(22,163,122,.09); color: #159875; font-size: 8px; font-weight: 900; }

    .br-features-section { background: var(--br-paper-deep); }
    .br-features-grid { display: grid; grid-template-columns: repeat(3, minmax(0,1fr)); gap: 13px; margin-top: 44px; }
    .br-feature-card {
        min-height: 208px;
        border: 1px solid var(--br-line);
        border-radius: 18px;
        padding: 25px 24px;
        background: var(--br-surface);
        transition: transform .2s ease, box-shadow .2s ease, border-color .2s ease;
    }

    .br-feature-card:hover { transform: translateY(-4px); border-color: rgba(99,102,241,.38); box-shadow: var(--br-shadow); }
    .br-feature-icon { display: inline-flex; width: 42px; height: 42px; align-items: center; justify-content: center; border-radius: 14px; background: rgba(99,102,241,.09); color: var(--br-indigo); }
    .br-feature-icon svg { width: 20px; height: 20px; }
    .br-feature-card:nth-child(3n + 2) .br-feature-icon { background: rgba(255,122,102,.12); color: #e77f6d; }
    .br-feature-card:nth-child(3n) .br-feature-icon { background: rgba(22,163,122,.10); color: #149b78; }
    .br-feature-card h3 { margin-top: 20px; color: var(--br-ink); font-size: 15px; font-weight: 900; }
    .br-feature-card p { margin-top: 7px; color: var(--br-muted); font-size: 12px; line-height: 1.9; }

    .br-business-section { position: relative; overflow: hidden; background: #162541; color: #fff; }
    .br-business-section::before { position: absolute; top: -250px; inset-inline-end: -130px; width: 500px; height: 500px; border: 1px solid rgba(255,255,255,.10); border-radius: 50%; box-shadow: 0 0 0 55px rgba(255,255,255,.025), 0 0 0 110px rgba(255,255,255,.018); content: ""; }
    .br-business-section .br-section-title { color: #fff; }
    .br-business-section .br-section-description { color: #b7c3d7; }
    .br-business-section .br-section-kicker { color: #b7b8ff; }
    .br-business-grid { position: relative; display: grid; grid-template-columns: repeat(4,minmax(0,1fr)); gap: 12px; margin-top: 42px; }
    .br-business-card { min-height: 194px; border: 1px solid rgba(255,255,255,.14); border-radius: 16px; padding: 22px 20px; background: rgba(255,255,255,.055); transition: background .2s ease, transform .2s ease, border-color .2s ease; }
    .br-business-card:hover { transform: translateY(-4px); border-color: rgba(255,255,255,.32); background: rgba(255,255,255,.10); }
    .br-business-symbol { width: 36px; height: 36px; display: inline-flex; align-items: center; justify-content: center; border: 1px solid rgba(255,255,255,.20); border-radius: 11px; color: #ffab99; font-size: 16px; font-weight: 800; }
    .br-business-card h3 { margin-top: 24px; color: #fff; font-size: 14px; font-weight: 900; }
    .br-business-card p { margin-top: 8px; color: #b5c1d5; font-size: 11px; line-height: 1.9; }

    .br-booking-section { background: var(--br-surface); }
    .br-booking-grid { display: grid; grid-template-columns: minmax(0,.9fr) minmax(0,1.1fr); align-items: center; gap: clamp(42px, 7vw, 100px); }
    .br-booking-steps { display: grid; gap: 8px; margin-top: 28px; }
    .br-booking-step { display: flex; align-items: center; gap: 13px; border: 1px solid var(--br-line); border-radius: 12px; padding: 11px 13px; background: var(--br-paper); }
    .br-booking-step-number { width: 30px; height: 30px; flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center; border-radius: 9px; background: var(--br-surface); color: var(--br-indigo); font-size: 9px; font-weight: 900; }
    .br-booking-step span:last-child { color: var(--br-ink); font-size: 12px; font-weight: 800; }
    .br-booking-preview { overflow: hidden; border: 1px solid var(--br-line); border-radius: 22px; padding: 22px; background: var(--br-surface); box-shadow: var(--br-shadow); }
    .br-booking-preview-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 15px; border-bottom: 1px solid var(--br-line); padding-bottom: 17px; }
    .br-booking-preview-head small { color: var(--br-indigo); font-size: 9px; font-weight: 900; letter-spacing: .12em; text-transform: uppercase; }
    .br-booking-preview-head h3 { margin-top: 7px; color: var(--br-ink); font-size: 19px; font-weight: 900; }
    .br-booking-preview-head span { border: 1px solid var(--br-line); border-radius: 999px; padding: 6px 9px; color: var(--br-muted); font-size: 8px; font-weight: 800; }
    .br-booking-field { margin-top: 18px; }
    .br-booking-field-label { margin-bottom: 9px; color: var(--br-muted); font-size: 9px; font-weight: 900; letter-spacing: .08em; text-transform: uppercase; }
    .br-booking-service { display: flex; align-items: center; justify-content: space-between; gap: 12px; border: 1px solid rgba(99,102,241,.42); border-radius: 11px; padding: 13px; background: rgba(99,102,241,.055); color: var(--br-ink); font-size: 11px; font-weight: 900; }
    .br-booking-service strong { color: var(--br-indigo); }
    .br-booking-days { display: grid; grid-template-columns: repeat(4,minmax(0,1fr)); gap: 8px; }
    .br-booking-day { border: 1px solid var(--br-line); border-radius: 10px; padding: 12px 4px; background: var(--br-paper); color: var(--br-muted); text-align: center; }
    .br-booking-day small { display: block; font-size: 8px; font-weight: 700; }
    .br-booking-day strong { display: block; margin-top: 5px; font-size: 14px; font-weight: 900; }
    .br-booking-day.is-selected { border-color: var(--br-indigo); background: var(--br-indigo); color: #fff; box-shadow: 0 7px 16px rgba(99,102,241,.2); }
    .br-booking-times { display: grid; grid-template-columns: repeat(3,minmax(0,1fr)); gap: 8px; }
    .br-booking-time { border: 1px solid var(--br-line); border-radius: 9px; padding: 10px 5px; color: var(--br-muted); font-size: 10px; font-weight: 800; text-align: center; }
    .br-booking-time.is-selected { border-color: var(--br-indigo); background: rgba(99,102,241,.08); color: var(--br-indigo); }
    .br-booking-preview-foot { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-top: 19px; border-top: 1px solid var(--br-line); padding-top: 16px; }
    .br-booking-preview-foot p { max-width: 250px; color: var(--br-muted); font-size: 9px; line-height: 1.7; }
    .br-booking-preview-foot span { border-radius: 999px; padding: 10px 15px; background: #182541; color: #fff; font-size: 10px; font-weight: 900; }

    .br-trust-section { background: var(--br-paper-deep); }
    .br-trust-grid { display: grid; grid-template-columns: minmax(0,.85fr) minmax(0,1.15fr); gap: clamp(35px,6vw,80px); align-items: center; }
    .br-trust-list { display: grid; grid-template-columns: repeat(2,minmax(0,1fr)); gap: 10px; }
    .br-trust-item { display: flex; align-items: flex-start; gap: 11px; min-height: 88px; border: 1px solid var(--br-line); border-radius: 14px; padding: 16px; background: var(--br-surface); }
    .br-trust-check { width: 23px; height: 23px; flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; background: rgba(22,163,122,.10); color: #159875; font-size: 11px; font-weight: 900; }
    .br-trust-item p { color: var(--br-ink); font-size: 11px; font-weight: 800; line-height: 1.75; }

    .br-faq-section { background: var(--br-paper); }
    .br-faq-layout { display: grid; grid-template-columns: minmax(0,.75fr) minmax(0,1.25fr); gap: clamp(36px,7vw,100px); }
    .br-faq-list { border-top: 1px solid var(--br-line); }
    .br-faq-item { border-bottom: 1px solid var(--br-line); }
    .br-faq-item summary { display: flex; align-items: center; justify-content: space-between; gap: 18px; cursor: pointer; list-style: none; padding-block: 21px; color: var(--br-ink); font-size: 13px; font-weight: 900; line-height: 1.65; }
    .br-faq-item summary::-webkit-details-marker { display: none; }
    .br-faq-plus { width: 27px; height: 27px; flex: 0 0 auto; display: inline-flex; align-items: center; justify-content: center; border: 1px solid var(--br-line); border-radius: 50%; color: var(--br-indigo); font-size: 17px; font-weight: 400; transition: transform .2s ease, background .2s ease; }
    .br-faq-item[open] .br-faq-plus { transform: rotate(45deg); background: rgba(99,102,241,.08); }
    .br-faq-item p { max-width: 700px; padding: 0 45px 21px 0; color: var(--br-muted); font-size: 12px; line-height: 1.95; }
    [dir="rtl"] .br-faq-item p { padding: 0 0 21px 45px; }

    .br-cta-section { position: relative; overflow: hidden; padding-block: 76px; background: #101b31; color: #fff; }
    .br-cta-section::before { position: absolute; top: -280px; inset-inline-end: 5%; width: 540px; height: 540px; border: 1px solid rgba(255,255,255,.12); border-radius: 50%; box-shadow: 0 0 0 60px rgba(255,255,255,.025), 0 0 0 120px rgba(255,255,255,.018); content: ""; }
    .br-cta-inner { position: relative; display: flex; align-items: center; justify-content: space-between; gap: 35px; }
    .br-cta-inner h2 { max-width: 720px; color: #fff; font-size: clamp(30px,4vw,48px); font-weight: 900; letter-spacing: -.04em; line-height: 1.13; }
    .br-cta-inner p { max-width: 590px; margin-top: 13px; color: #b8c4d7; font-size: 14px; line-height: 1.85; }
    .br-cta-inner .br-button-primary { flex: 0 0 auto; border-color: #fff; background: #fff; color: #182541 !important; box-shadow: none; }
    .br-cta-inner .br-button-primary:hover { background: #e9eafc; }

    @media (max-width: 1100px) {
        .br-hero-grid { grid-template-columns: minmax(0,.9fr) minmax(0,1.1fr); gap: 32px; }
        .br-window-body { grid-template-columns: 102px minmax(0,1fr); }
        .br-window-content { padding: 16px 13px; }
        .br-window-stats { gap: 6px; }
        .br-window-stat { padding: 8px 7px; }
        .br-workflow-card { padding: 21px 18px; }
    }

    @media (max-width: 900px) {
        .br-header-inner { min-height: 70px; }
        .br-hero-grid,
        .br-product-grid,
        .br-booking-grid,
        .br-trust-grid,
        .br-faq-layout { grid-template-columns: minmax(0,1fr); }
        .br-hero-copy { max-width: 720px; }
        .br-hero-stage { width: min(100%, 720px); margin-inline: auto; }
        .br-window { transform: none; }
        [dir="rtl"] .br-window { transform: none; }
        .br-hero-grid { padding-block: 72px 62px; }
        .br-workflow-grid { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .br-features-grid { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .br-business-grid { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .br-product-copy { max-width: 720px; }
        .br-booking-grid { gap: 38px; }
        .br-trust-grid { gap: 32px; }
        .br-faq-layout { gap: 30px; }
    }

    @media (max-width: 600px) {
        .br-header-inner,
        .br-footer-main,
        .br-footer-bottom { width: min(100% - 30px, 1280px); }
        .br-header-inner { min-height: 66px; gap: 12px; }
        .br-site-brand { width: 142px; height: 45px; }
        .br-container { width: min(100% - 32px, 1280px); }
        .br-hero-grid { padding-block: 58px 47px; }
        .br-hero h1 { font-size: clamp(39px, 11vw, 56px); }
        .br-hero-description { margin-top: 18px; font-size: 14px; }
        .br-hero-actions { display: grid; grid-template-columns: 1fr; margin-top: 27px; }
        .br-hero-actions a { width: 100%; }
        .br-hero-proof { gap: 11px 15px; margin-top: 27px; padding-top: 19px; }
        .br-proof-item { font-size: 10px; }
        .br-hero-stage { padding: 7px 0 34px; }
        .br-window { border-radius: 16px; }
        .br-window-body { grid-template-columns: 1fr; min-height: 0; }
        .br-window-sidebar { display: none; }
        .br-window-content { padding: 15px 12px; }
        .br-window-stats { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .br-window-stat-label { min-height: auto; }
        .br-window-stat-value { font-size: 19px; }
        .br-floating-card { inset-inline-start: 8px; bottom: 0; padding: 9px 11px; gap: 8px; }
        .br-floating-icon { width: 30px; height: 30px; }
        .br-floating-copy strong { font-size: 9px; }
        .br-floating-copy small { font-size: 8px; }
        .br-hero-bottom-inner { width: min(100% - 32px, 1280px); min-height: auto; display: block; padding-block: 18px; }
        .br-hero-bottom-label { display: block; margin-bottom: 12px; font-size: 9px; }
        .br-hero-bottom-items { gap: 10px 18px; font-size: 10px; }
        .br-section { padding-block: 65px; }
        .br-section-title { font-size: 32px; }
        .br-section-description { font-size: 13px; }
        .br-workflow-grid,
        .br-features-grid,
        .br-business-grid { grid-template-columns: 1fr; gap: 10px; margin-top: 30px; }
        .br-workflow-card { min-height: auto; padding: 20px; }
        .br-workflow-card h3 { margin-top: 17px; }
        .br-feature-card { min-height: auto; padding: 21px; }
        .br-feature-card h3 { margin-top: 14px; }
        .br-business-card { min-height: auto; padding: 21px; }
        .br-business-card h3 { margin-top: 15px; }
        .br-dashboard-card { padding: 12px; border-radius: 16px; }
        .br-dashboard-stat { padding: 10px 9px; }
        .br-dashboard-stat strong { font-size: 21px; }
        .br-booking-preview { padding: 16px; border-radius: 17px; }
        .br-booking-times { grid-template-columns: repeat(2,minmax(0,1fr)); }
        .br-trust-list { grid-template-columns: 1fr; }
        .br-trust-item { min-height: auto; }
        .br-faq-item summary { padding-block: 18px; font-size: 12px; }
        .br-faq-item p { font-size: 11px; }
        .br-cta-section { padding-block: 58px; }
        .br-cta-inner { display: grid; gap: 24px; }
        .br-cta-inner h2 { font-size: 34px; }
        .br-cta-inner .br-button-primary { width: 100%; }
        .br-footer-main { display: grid; gap: 24px; padding-block: 32px; }
        .br-footer-links { gap: 13px 18px; }
        .br-footer-bottom { display: grid; gap: 5px; }
    }

    @media (max-width: 380px) {
        .br-window-topbar { padding-inline: 12px; }
        .br-window-content { padding-inline: 9px; }
        .br-agenda-row { gap: 6px; padding-inline: 8px; }
        .br-agenda-name { font-size: 8px; }
        .br-agenda-status { font-size: 7px; }
        .br-booking-preview-foot { align-items: flex-start; flex-direction: column; }
        .br-booking-preview-foot span { align-self: stretch; text-align: center; }
    }

    @media (prefers-reduced-motion: reduce) {
        .br-marketing *,
        .br-site-header *,
        .br-site-footer * { scroll-behavior: auto !important; transition-duration: .01ms !important; animation-duration: .01ms !important; }
    }
</style>
@endpush

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/bookresa-premium-home.css') }}?v=20261202-1">
@endpush

@section('content')
<main class="br-marketing">
    <section class="br-hero">
        <div class="br-container br-hero-grid">
            <div class="br-hero-copy">
                <p class="br-eyebrow"><span class="br-eyebrow-dot"></span>{{ __('app.home_ui.eyebrow') }}</p>
                <h1>{{ __('app.home_ui.hero_title') }}</h1>
                <p class="br-hero-description">{{ __('app.home_ui.hero_description') }}</p>

                <div class="br-hero-actions">
                    <a href="{{ route('register') }}" class="br-button-primary">
                        {{ __('app.home_ui.start_free') }}
                        <span aria-hidden="true">↗</span>
                    </a>
                    <a href="#how-it-works" class="br-button-light">
                        {{ __('app.home_ui.explore_features') }}
                        <span aria-hidden="true">↓</span>
                    </a>
                </div>

                <div class="br-hero-proof">
                    @foreach ([
                        __('app.home_ui.proof_bookings'),
                        __('app.home_ui.proof_team'),
                        __('app.home_ui.proof_growth'),
                    ] as $proof)
                        <span class="br-proof-item"><span class="br-proof-check">✓</span>{{ $proof }}</span>
                    @endforeach
                </div>
            </div>

            <div class="br-hero-stage" aria-label="{{ __('app.home_ui.product_preview') }}">
                <div class="br-window">
                    <div class="br-window-topbar">
                        <div class="br-window-brand"><span class="br-window-mark">B</span> BookResa <span class="br-window-live">{{ $isArabic ? 'معاينة مباشرة' : 'Live preview' }}</span></div>
                        <span class="br-window-date">{{ __('app.dashboard_ui.today') }}</span>
                    </div>
                    <div class="br-window-body">
                        <aside class="br-window-sidebar" aria-hidden="true">
                            <p class="br-window-side-label">{{ $isArabic ? 'مساحة العمل' : 'Workspace' }}</p>
                            <div class="br-window-side-link is-active"><span class="br-window-side-icon">▦</span>{{ __('app.dashboard_ui.summary') }}</div>
                            <div class="br-window-side-link"><span class="br-window-side-icon">◷</span>{{ __('app.home_ui.proof_bookings') }}</div>
                            <div class="br-window-side-link"><span class="br-window-side-icon">♧</span>{{ __('app.home_ui.proof_team') }}</div>
                            <div class="br-window-side-link"><span class="br-window-side-icon">◇</span>{{ __('app.home_ui.proof_growth') }}</div>
                        </aside>

                        <div class="br-window-content">
                            <div class="br-window-title-row">
                                <div>
                                    <p class="br-window-title">{{ __('app.dashboard_ui.summary') }}</p>
                                    <p class="br-window-subtitle">{{ __('app.dashboard_ui.today') }} · BookResa</p>
                                </div>
                                <span class="br-window-date">{{ $isArabic ? 'نظرة عامة' : 'Overview' }}</span>
                            </div>

                            <div class="br-window-stats">
                                @foreach ($stats as $stat)
                                    <div class="br-window-stat {{ $stat[2] }}">
                                        <span class="br-window-stat-label">{{ $stat[0] }}</span>
                                        <strong class="br-window-stat-value">{{ $stat[1] }}</strong>
                                    </div>
                                @endforeach
                            </div>

                            <div class="br-window-agenda">
                                <div class="br-window-agenda-head">
                                    <span>{{ __('app.dashboard_ui.upcoming') }}</span>
                                    <span>{{ $isArabic ? 'جدول اليوم' : 'Today’s schedule' }}</span>
                                </div>
                                @foreach ($appointments as $appointment)
                                    <div class="br-agenda-row">
                                        <span class="br-agenda-time">{{ $appointment[0] }}</span>
                                        <span class="br-agenda-avatar">{{ $appointment[2] }}</span>
                                        <span class="br-agenda-name">{{ $appointment[1] }}</span>
                                        <span class="br-agenda-status">{{ __('app.dashboard_ui.status_confirmed') }}</span>
                                    </div>
                                @endforeach
                            </div>

                            <div class="br-window-chart" aria-hidden="true">
                                @foreach (range(1, 7) as $bar)
                                    <span></span>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>

                <div class="br-floating-card">
                    <span class="br-floating-icon">✓</span>
                    <span class="br-floating-copy">
                        <strong>{{ $isArabic ? 'كل شيء في مكان واحد' : 'Everything in sync' }}</strong>
                        <small>{{ $isArabic ? 'الحجوزات والفريق والعملاء' : 'Bookings, team & customers' }}</small>
                    </span>
                    <span class="br-floating-check">↗</span>
                </div>
            </div>
        </div>

        <div class="br-hero-bottom">
            <div class="br-hero-bottom-inner">
                <span class="br-hero-bottom-label">{{ $isArabic ? 'إدارة أكثر وضوحًا من البداية للنهاية' : 'A clearer way to run the whole day' }}</span>
                <div class="br-hero-bottom-items">
                    <span>{{ __('app.home_ui.proof_bookings') }}</span>
                    <span>{{ __('app.home_ui.proof_team') }}</span>
                    <span>{{ __('app.home_ui.proof_growth') }}</span>
                    <span>{{ __('app.home_ui.feature_billing_title') }}</span>
                </div>
            </div>
        </div>
    </section>

    <section id="how-it-works" class="br-section br-workflow-section">
        <div class="br-container">
            <div class="br-section-heading">
                <p class="br-section-kicker">{{ __('app.home_ui.workflow_eyebrow') }}</p>
                <h2 class="br-section-title">{{ __('app.home_ui.workflow_title') }}</h2>
                <p class="br-section-description">{{ __('app.home_ui.workflow_description') }}</p>
            </div>

            <div class="br-workflow-grid">
                @foreach ($workflow as $index => $step)
                    <article class="br-workflow-card">
                        <span class="br-workflow-number">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                        <h3>{{ $step[0] }}</h3>
                        <p>{{ $step[1] }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="br-section br-product-section">
        <div class="br-container br-product-grid">
            <div class="br-product-copy">
                <p class="br-section-kicker">{{ __('app.home_ui.product_eyebrow') }}</p>
                <h2 class="br-section-title">{{ __('app.home_ui.product_title') }}</h2>
                <p class="br-section-description">{{ __('app.home_ui.product_description') }}</p>

                <div class="br-product-points">
                    @foreach ([
                        [__('app.home_ui.feature_bookings_title'), __('app.home_ui.feature_bookings_text')],
                        [__('app.home_ui.feature_calendar_title'), __('app.home_ui.feature_calendar_text')],
                        [__('app.home_ui.feature_services_title'), __('app.home_ui.feature_services_text')],
                        [__('app.home_ui.feature_customers_title'), __('app.home_ui.feature_customers_text')],
                    ] as $point)
                        <div class="br-product-point">
                            <span class="br-point-check">✓</span>
                            <div>
                                <strong>{{ $point[0] }}</strong>
                                <p>{{ $point[1] }}</p>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="br-dashboard-card">
                <div class="br-dashboard-top">
                    <strong>{{ __('app.dashboard_ui.summary') }}</strong>
                    <span>{{ __('app.home_ui.product_preview') }}</span>
                </div>

                <div class="br-dashboard-stats">
                    @foreach ($stats as $stat)
                        <div class="br-dashboard-stat">
                            <small>{{ $stat[0] }}</small>
                            <strong>{{ $stat[1] }}</strong>
                        </div>
                    @endforeach
                </div>

                <div class="br-dashboard-agenda">
                    <div class="br-dashboard-agenda-title">
                        <span>{{ __('app.dashboard_ui.upcoming') }}</span>
                        <span>{{ __('app.dashboard_ui.today') }}</span>
                    </div>
                    @foreach ($appointments as $appointment)
                        <div class="br-dashboard-appointment">
                            <span class="br-dashboard-time">{{ $appointment[0] }}</span>
                            <span class="br-dashboard-avatar">{{ $appointment[2] }}</span>
                            <span class="br-dashboard-name">{{ $appointment[1] }}</span>
                            <span class="br-dashboard-status">{{ __('app.dashboard_ui.status_confirmed') }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section id="features" class="br-section br-features-section">
        <div class="br-container">
            <div class="br-section-heading is-centered">
                <p class="br-section-kicker">{{ __('app.home_ui.features_eyebrow') }}</p>
                <h2 class="br-section-title">{{ __('app.home_ui.features_title') }}</h2>
                <p class="br-section-description">{{ __('app.home_ui.features_description') }}</p>
            </div>

            <div class="br-features-grid">
                @foreach ($features as $feature)
                    <article class="br-feature-card">
                        <span class="br-feature-icon" aria-hidden="true">
                            @if ($feature[2] === 'calendar')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3.5" y="5" width="17" height="16" rx="3"/><path d="M7.5 3v4M16.5 3v4M3.5 10h17M8 14h3M8 17h6"/></svg>
                            @elseif ($feature[2] === 'clock')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/></svg>
                            @elseif ($feature[2] === 'spark')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path d="m12 2 1.7 6.3L20 10l-6.3 1.7L12 18l-1.7-6.3L4 10l6.3-1.7L12 2ZM19 16l.8 2.2L22 19l-2.2.8L19 22l-.8-2.2L16 19l2.2-.8L19 16Z"/></svg>
                            @elseif ($feature[2] === 'users')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="9" cy="8" r="3.5"/><path d="M2.8 20a6.2 6.2 0 0 1 12.4 0M16 5.2a3.5 3.5 0 0 1 0 6.8M17 14a5.5 5.5 0 0 1 4.2 5.3"/></svg>
                            @elseif ($feature[2] === 'user')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>
                            @else
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3" y="5" width="18" height="14" rx="3"/><path d="M3 10h18M7 15h4"/></svg>
                            @endif
                        </span>
                        <h3>{{ $feature[0] }}</h3>
                        <p>{{ $feature[1] }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section id="for-businesses" class="br-section br-business-section">
        <div class="br-container">
            <div class="br-section-heading">
                <p class="br-section-kicker">{{ __('app.home_ui.businesses_eyebrow') }}</p>
                <h2 class="br-section-title">{{ __('app.home_ui.businesses_title') }}</h2>
                <p class="br-section-description">{{ __('app.home_ui.businesses_description') }}</p>
            </div>

            <div class="br-business-grid">
                @foreach ($businesses as $business)
                    <article class="br-business-card">
                        <span class="br-business-symbol" aria-hidden="true">
                            @if ($business[2] === 'plus') ＋
                            @elseif ($business[2] === 'tooth') ◇
                            @elseif ($business[2] === 'scissors') ✂
                            @else ✳
                            @endif
                        </span>
                        <h3>{{ $business[0] }}</h3>
                        <p>{{ $business[1] }}</p>
                    </article>
                @endforeach
            </div>
        </div>
    </section>

    <section class="br-section br-booking-section">
        <div class="br-container br-booking-grid">
            <div>
                <p class="br-section-kicker">{{ __('app.home_ui.booking_eyebrow') }}</p>
                <h2 class="br-section-title">{{ __('app.home_ui.booking_title') }}</h2>
                <p class="br-section-description">{{ __('app.home_ui.booking_description') }}</p>

                <div class="br-booking-steps">
                    @foreach ($bookingSteps as $index => $step)
                        <div class="br-booking-step">
                            <span class="br-booking-step-number">{{ str_pad((string) ($index + 1), 2, '0', STR_PAD_LEFT) }}</span>
                            <span>{{ $step }}</span>
                        </div>
                    @endforeach
                </div>
            </div>

            <div class="br-booking-preview">
                <div class="br-booking-preview-head">
                    <div>
                        <small>{{ __('app.home_ui.preview_label') }}</small>
                        <h3>{{ __('app.home_ui.booking_preview_title') }}</h3>
                    </div>
                    <span>{{ $isArabic ? 'خطوات بسيطة' : 'Simple flow' }}</span>
                </div>

                <div class="br-booking-field">
                    <p class="br-booking-field-label">{{ __('app.home_ui.booking_service_label') }}</p>
                    <div class="br-booking-service">
                        <span>{{ __('app.home_ui.preview_service_1') }}</span>
                        <strong>{{ __('app.home_ui.preview_selected') }}</strong>
                    </div>
                </div>

                <div class="br-booking-field">
                    <p class="br-booking-field-label">{{ __('app.home_ui.booking_date_label') }}</p>
                    <div class="br-booking-days">
                        @foreach (['24','25','26','27'] as $index => $day)
                            <span class="br-booking-day {{ $day === '26' ? 'is-selected' : '' }}">
                                <small>{{ $weekdayLabels[$index] }}</small>
                                <strong>{{ $day }}</strong>
                            </span>
                        @endforeach
                    </div>
                </div>

                <div class="br-booking-field">
                    <p class="br-booking-field-label">{{ __('app.home_ui.booking_time_label') }}</p>
                    <div class="br-booking-times">
                        @foreach (['09:00','10:30','11:30','13:00','14:00','15:30'] as $time)
                            <span class="br-booking-time {{ $time === '11:30' ? 'is-selected' : '' }}">{{ $time }}</span>
                        @endforeach
                    </div>
                </div>

                <div class="br-booking-preview-foot">
                    <p>{{ __('app.home_ui.booking_secure_note') }}</p>
                    <span>{{ __('app.home_ui.booking_preview_cta') }} ↗</span>
                </div>
            </div>
        </div>
    </section>

    <section class="br-section br-trust-section">
        <div class="br-container br-trust-grid">
            <div>
                <p class="br-section-kicker">{{ __('app.home_ui.trust_eyebrow') }}</p>
                <h2 class="br-section-title">{{ __('app.home_ui.trust_title') }}</h2>
                <p class="br-section-description">{{ __('app.home_ui.trust_description') }}</p>
            </div>
            <div class="br-trust-list">
                @foreach ($trustItems as $item)
                    <div class="br-trust-item">
                        <span class="br-trust-check">✓</span>
                        <p>{{ $item }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </section>

    <section id="faq" class="br-section br-faq-section">
        <div class="br-container br-faq-layout">
            <div>
                <p class="br-section-kicker">{{ __('app.home_ui.faq_eyebrow') }}</p>
                <h2 class="br-section-title">{{ __('app.home_ui.faq_title') }}</h2>
                <p class="br-section-description">{{ __('app.home_ui.faq_description') }}</p>
            </div>

            <div class="br-faq-list">
                @foreach ($faqs as $faq)
                    <details class="br-faq-item">
                        <summary>
                            <span>{{ $faq[0] }}</span>
                            <span class="br-faq-plus" aria-hidden="true">+</span>
                        </summary>
                        <p>{{ $faq[1] }}</p>
                    </details>
                @endforeach
            </div>
        </div>
    </section>

    <section class="br-cta-section">
        <div class="br-container br-cta-inner">
            <div>
                <p class="br-eyebrow"><span class="br-eyebrow-dot"></span>{{ __('app.home_ui.cta_eyebrow') }}</p>
                <h2>{{ __('app.home_ui.cta_title') }}</h2>
                <p>{{ __('app.home_ui.cta_description') }}</p>
            </div>
            <a href="{{ route('register') }}" class="br-button-primary">
                {{ __('app.home_ui.start_free') }}
                <span aria-hidden="true">↗</span>
            </a>
        </div>
    </section>
</main>
@endsection

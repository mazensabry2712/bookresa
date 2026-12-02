@extends('layouts.public')

@if ($page === 'about')
    @section('seo_title', __('public.about.meta_title'))
    @section('seo_description', __('public.about.meta_description'))
@elseif ($page === 'features')
    @section('seo_title', __('public.features.meta_title'))
    @section('seo_description', __('public.features.meta_description'))
@elseif ($page === 'solutions')
    @section('seo_title', __('public.solutions.meta_title'))
    @section('seo_description', __('public.solutions.meta_description'))
@elseif ($page === 'pricing')
    @section('seo_title', __('public.pricing.meta_title'))
    @section('seo_description', __('public.pricing.meta_description'))
    @section('seo_robots', $plans->isEmpty() ? 'noindex,follow' : 'index,follow')
@elseif ($page === 'contact')
    @section('seo_title', __('public.contact.meta_title'))
    @section('seo_description', __('public.contact.meta_description'))
@endif

@section('content')
<main class="br-content-page br-marketing-page br-page-{{ $page }}">
    <section class="br-marketing-hero">
        <div class="br-container br-marketing-hero-grid">
            <div class="br-marketing-copy">
                <p class="br-page-eyebrow">{{ __('public.'.$page.'.eyebrow') }}</p>
                <h1 class="br-page-title">{{ __('public.'.$page.'.title') }}</h1>
                <p class="br-page-lead">{{ __('public.'.$page.'.lead') }}</p>

                @if ($page === 'about')
                    <div class="br-marketing-actions">
                        <a class="br-button-primary" href="{{ route('features', ['locale' => app()->getLocale()]) }}">{{ __('public.about.cta_button') }} <span aria-hidden="true">↗</span></a>
                    </div>
                @elseif ($page === 'features')
                    <div class="br-marketing-actions">
                        <a class="br-button-primary" href="{{ route('register', ['locale' => app()->getLocale()]) }}">{{ __('public.features.cta_button') }} <span aria-hidden="true">↗</span></a>
                    </div>
                @elseif ($page === 'solutions')
                    <div class="br-marketing-actions">
                        <a class="br-button-primary" href="{{ route('contact', ['locale' => app()->getLocale()]) }}">{{ __('public.solutions.cta_button') }} <span aria-hidden="true">↗</span></a>
                    </div>
                @elseif ($page === 'pricing')
                    <div class="br-marketing-actions">
                        <a class="br-button-primary" href="{{ route('contact', ['locale' => app()->getLocale()]) }}">{{ __('public.pricing.contact') }} <span aria-hidden="true">↗</span></a>
                    </div>
                @endif
            </div>

            <div class="br-hero-art br-hero-art-{{ $page }}" aria-hidden="true">
                @if ($page === 'about')
                    <div class="br-art-window br-art-journey">
                        <div class="br-art-window-head">
                            <span class="br-art-window-brand"><i></i><i></i><i></i></span>
                            <span>BOOKRESA / WORKFLOW</span>
                            <span class="br-art-window-status">● {{ app()->getLocale() === 'ar' ? 'منظّم' : 'Connected' }}</span>
                        </div>
                        <div class="br-art-journey-body">
                            <div class="br-art-kicker">{{ app()->getLocale() === 'ar' ? 'رحلة الموعد' : 'THE APPOINTMENT JOURNEY' }}</div>
                            <div class="br-art-journey-line">
                                <span class="br-art-journey-icon">01</span>
                                <span class="br-art-journey-copy"><strong>{{ app()->getLocale() === 'ar' ? 'اختيار الخدمة' : 'Choose a service' }}</strong><small>{{ app()->getLocale() === 'ar' ? 'العميل يحدد ما يحتاجه' : 'The customer picks what they need' }}</small></span>
                                <b>✓</b>
                            </div>
                            <div class="br-art-journey-line">
                                <span class="br-art-journey-icon">02</span>
                                <span class="br-art-journey-copy"><strong>{{ app()->getLocale() === 'ar' ? 'تحديد الموعد' : 'Find a time' }}</strong><small>{{ app()->getLocale() === 'ar' ? 'الأوقات المتاحة بوضوح' : 'Availability stays clear' }}</small></span>
                                <b>✓</b>
                            </div>
                            <div class="br-art-journey-line">
                                <span class="br-art-journey-icon">03</span>
                                <span class="br-art-journey-copy"><strong>{{ app()->getLocale() === 'ar' ? 'استعداد الفريق' : 'Team is ready' }}</strong><small>{{ app()->getLocale() === 'ar' ? 'التفاصيل في مساحة واحدة' : 'The details stay together' }}</small></span>
                                <b>✓</b>
                            </div>
                            <div class="br-art-journey-footer"><span>{{ app()->getLocale() === 'ar' ? 'من أول اختيار إلى متابعة الموعد' : 'From first choice to follow-through' }}</span><span>↗</span></div>
                        </div>
                    </div>
                    <div class="br-art-floating-note"><span>✦</span><div><strong>{{ app()->getLocale() === 'ar' ? 'تجربة مترابطة' : 'One connected experience' }}</strong><small>{{ app()->getLocale() === 'ar' ? 'للعميل والفريق' : 'For customers and teams' }}</small></div></div>
                @elseif ($page === 'features')
                    <div class="br-art-dashboard">
                        <div class="br-art-dashboard-side">
                            <span class="br-art-dashboard-logo">B.</span>
                            <i class="is-active">▦</i><i>◷</i><i>◇</i><i>♙</i><i>⌘</i>
                        </div>
                        <div class="br-art-dashboard-main">
                            <div class="br-art-dashboard-top"><span>{{ app()->getLocale() === 'ar' ? 'مساحة العمل' : 'Workspace overview' }}</span><small>● {{ app()->getLocale() === 'ar' ? 'مباشر' : 'Organised' }}</small></div>
                            <div class="br-art-dashboard-welcome">{{ app()->getLocale() === 'ar' ? 'كل شيء في مكانه.' : 'Everything in its place.' }}</div>
                            <div class="br-art-dashboard-sub">{{ app()->getLocale() === 'ar' ? 'نظرة واحدة على تفاصيل التشغيل' : 'A clearer view of daily operations' }}</div>
                            <div class="br-art-mini-stats"><div><small>{{ app()->getLocale() === 'ar' ? 'الحجوزات' : 'Bookings' }}</small><b>▤</b></div><div><small>{{ app()->getLocale() === 'ar' ? 'التقويم' : 'Calendar' }}</small><b>▦</b></div><div><small>{{ app()->getLocale() === 'ar' ? 'العملاء' : 'Customers' }}</small><b>♙</b></div></div>
                            <div class="br-art-schedule">
                                <div class="br-art-schedule-head"><strong>{{ app()->getLocale() === 'ar' ? 'جدول اليوم' : 'Today’s schedule' }}</strong><span>{{ app()->getLocale() === 'ar' ? 'عرض اليوم' : 'Day view' }}</span></div>
                                <div class="br-art-schedule-row"><time>09:00</time><i></i><span>{{ app()->getLocale() === 'ar' ? 'استشارة' : 'Consultation' }}</span><b>{{ app()->getLocale() === 'ar' ? 'مؤكد' : 'Confirmed' }}</b></div>
                                <div class="br-art-schedule-row"><time>11:30</time><i></i><span>{{ app()->getLocale() === 'ar' ? 'موعد متابعة' : 'Follow-up' }}</span><b>{{ app()->getLocale() === 'ar' ? 'مؤكد' : 'Confirmed' }}</b></div>
                                <div class="br-art-schedule-row"><time>14:00</time><i></i><span>{{ app()->getLocale() === 'ar' ? 'خدمة جديدة' : 'New service' }}</span><b>{{ app()->getLocale() === 'ar' ? 'قادم' : 'Upcoming' }}</b></div>
                            </div>
                        </div>
                    </div>
                    <div class="br-art-floating-note"><span>⌘</span><div><strong>{{ app()->getLocale() === 'ar' ? 'مساحة عمل واحدة' : 'One workspace' }}</strong><small>{{ app()->getLocale() === 'ar' ? 'حجوزات، فريق، وعملاء' : 'Bookings, team and customers' }}</small></div></div>
                @elseif ($page === 'solutions')
                    <div class="br-art-calendar">
                        <div class="br-art-calendar-head"><div><small>{{ app()->getLocale() === 'ar' ? 'جدول النشاط' : 'BUSINESS CALENDAR' }}</small><strong>{{ app()->getLocale() === 'ar' ? 'أسبوع أكثر تنظيمًا' : 'A more organised week' }}</strong></div><span>↗</span></div>
                        <div class="br-art-week"><span></span><span>{{ app()->getLocale() === 'ar' ? 'أحد' : 'SUN' }}</span><span>{{ app()->getLocale() === 'ar' ? 'إثنين' : 'MON' }}</span><span>{{ app()->getLocale() === 'ar' ? 'ثلاثاء' : 'TUE' }}</span><span>{{ app()->getLocale() === 'ar' ? 'أربعاء' : 'WED' }}</span><span>{{ app()->getLocale() === 'ar' ? 'خميس' : 'THU' }}</span></div>
                        <div class="br-art-calendar-grid">
                            <div class="br-art-time-labels"><span>09:00</span><span>11:00</span><span>13:00</span><span>15:00</span></div>
                            <div class="br-art-day is-soft"><i></i><i></i><i></i></div>
                            <div class="br-art-day"><i class="is-purple"></i><i></i><i class="is-coral"></i></div>
                            <div class="br-art-day"><i></i><i class="is-teal"></i><i></i></div>
                            <div class="br-art-day"><i class="is-coral"></i><i></i><i class="is-purple"></i></div>
                            <div class="br-art-day"><i></i><i class="is-teal"></i><i></i></div>
                        </div>
                        <div class="br-art-calendar-foot"><span><i class="is-purple"></i>{{ app()->getLocale() === 'ar' ? 'خدمة' : 'Service' }}</span><span><i class="is-coral"></i>{{ app()->getLocale() === 'ar' ? 'متابعة' : 'Follow-up' }}</span><span><i class="is-teal"></i>{{ app()->getLocale() === 'ar' ? 'فريق' : 'Team' }}</span></div>
                    </div>
                    <div class="br-art-floating-note"><span>◷</span><div><strong>{{ app()->getLocale() === 'ar' ? 'كل نشاط له إيقاعه' : 'Every business has a rhythm' }}</strong><small>{{ app()->getLocale() === 'ar' ? 'جدول يتكيف مع خدماتك' : 'Schedules shaped around your services' }}</small></div></div>
                @elseif ($page === 'pricing')
                    <div class="br-art-plan-stack">
                        <div class="br-art-plan-label">{{ app()->getLocale() === 'ar' ? 'خطط تناسب طريقة عملك' : 'PLANS THAT FIT YOUR WORK' }}</div>
                        <div class="br-art-plan-card is-back"><span></span><i></i><i></i></div>
                        <div class="br-art-plan-card is-middle"><span></span><i></i><i></i><i></i></div>
                        <div class="br-art-plan-card is-front"><div><span>{{ app()->getLocale() === 'ar' ? 'مساحة عملك' : 'YOUR WORKSPACE' }}</span><b>BookResa</b></div><strong>{{ app()->getLocale() === 'ar' ? 'خطة واضحة. تشغيل أسهل.' : 'A clear plan. A smoother day.' }}</strong><i></i><i></i><i></i></div>
                        <div class="br-art-plan-foot"><span>✓ {{ app()->getLocale() === 'ar' ? 'تفاصيل فوترة واضحة' : 'Clear billing details' }}</span><span>✓ {{ app()->getLocale() === 'ar' ? 'أدوات حسب الخطة' : 'Tools by plan' }}</span></div>
                    </div>
                @elseif ($page === 'contact')
                    <div class="br-art-conversation">
                        <div class="br-art-conversation-head"><span class="br-art-avatar">B</span><div><strong>BookResa</strong><small>{{ app()->getLocale() === 'ar' ? 'فريق التواصل' : 'Customer team' }}</small></div><i></i></div>
                        <div class="br-art-message is-received">{{ app()->getLocale() === 'ar' ? 'أهلًا بك في BookResa. يسعدنا معرفة المزيد عن نشاطك.' : 'Welcome to BookResa. We would love to learn more about your business.' }}</div>
                        <div class="br-art-message is-sent">{{ app()->getLocale() === 'ar' ? 'أريد تنظيم الحجوزات وجداول الفريق.' : 'I want to organise bookings and team schedules.' }}</div>
                        <div class="br-art-message is-received">{{ app()->getLocale() === 'ar' ? 'رائع. أخبرنا بما تحتاجه وسنساعدك في الخطوة التالية.' : 'Absolutely. Tell us what you need and we will help with the next step.' }}</div>
                        <div class="br-art-conversation-foot"><span>{{ app()->getLocale() === 'ar' ? 'ابدأ المحادثة برسالتك' : 'Start with your message' }}</span><b>↗</b></div>
                    </div>
                @endif
            </div>
        </div>
        <div class="br-hero-bottom">
            <div class="br-container br-hero-bottom-inner">
                <span>{{ app()->getLocale() === 'ar' ? 'BookResa يساعدك على' : 'BOOKRESA HELPS YOU' }}</span>
                <div><span>{{ app()->getLocale() === 'ar' ? 'تنظيم الحجوزات' : 'Organise bookings' }}</span><span>{{ app()->getLocale() === 'ar' ? 'إدارة الفريق' : 'Coordinate your team' }}</span><span>{{ app()->getLocale() === 'ar' ? 'متابعة التشغيل' : 'Stay in control' }}</span></div>
            </div>
        </div>
    </section>

    @if ($page === 'about')
        <section class="br-page-section br-about-intro">
            <div class="br-container br-about-intro-grid">
                <div class="br-about-intro-heading">
                    <p class="br-section-kicker">{{ __('public.about.section') }}</p>
                    <h2 class="br-section-title">{{ __('public.about.section_title') }}</h2>
                </div>
                <div class="br-about-intro-copy">
                    <p>{{ __('public.about.section_text') }}</p>
                    <div class="br-about-signature"><span>BR.</span><small>BOOKRESA / {{ app()->getLocale() === 'ar' ? 'طريقة عمل أوضح' : 'A CLEARER WAY TO WORK' }}</small></div>
                </div>
            </div>
            <div class="br-container br-about-pillars">
                @foreach (__('public.about.cards') as $index => $card)
                    <article class="br-about-pillar">
                        <span class="br-pillar-index">0{{ $index + 1 }}</span>
                        <span class="br-pillar-mark" aria-hidden="true">{{ ['↗', '◫', '✳'][$index] ?? '•' }}</span>
                        <h3>{{ $card[1] }}</h3>
                        <p>{{ $card[2] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        <section class="br-page-section br-about-principles">
            <div class="br-container br-about-principles-grid">
                <div class="br-about-principles-heading">
                    <p class="br-section-kicker">{{ __('public.about.eyebrow') }}</p>
                    <h2 class="br-section-title">{{ __('public.about.principles_title') }}</h2>
                    <p class="br-section-desc">{{ app()->getLocale() === 'ar' ? 'قرارات تصميمية تنطلق من احتياجات التشغيل اليومية، لا من إضافة مزيد من التعقيد.' : 'Product decisions grounded in daily operating needs, not in adding another layer of complexity.' }}</p>
                </div>
                <div class="br-principles">
                    @foreach (__('public.about.principles') as $index => $item)
                        <article class="br-principle"><b>0{{ $index + 1 }}</b><div><h3>{{ $item[0] }}</h3><p>{{ $item[1] }}</p></div><span aria-hidden="true">↗</span></article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="br-page-section br-about-audience">
            <div class="br-container br-about-audience-inner">
                <div><p class="br-section-kicker">{{ app()->getLocale() === 'ar' ? 'لمن صُمم' : 'WHO IT IS FOR' }}</p><h2 class="br-section-title">{{ __('public.about.audience_title') }}</h2><p>{{ __('public.about.audience_text') }}</p></div>
                <div class="br-tags">@foreach (__('public.about.audiences') as $item)<span>{{ $item }}</span>@endforeach</div>
            </div>
        </section>

    @elseif ($page === 'features')
        <section class="br-page-section br-features-section">
            <div class="br-container">
                <div class="br-section-head br-section-head-row">
                    <div><p class="br-section-kicker">{{ __('public.features.eyebrow') }}</p><h2 class="br-section-title">{{ __('public.features.flow_title') }}</h2></div>
                    <p class="br-section-desc">{{ app()->getLocale() === 'ar' ? 'أدوات التشغيل الأساسية مترابطة حتى لا تضطر إلى متابعة كل جزء في مكان مختلف.' : 'The essential parts of daily operations stay connected, so your team is not chasing details across separate tools.' }}</p>
                </div>
                <div class="br-feature-grid">
                    @foreach (__('public.features.cards') as $index => $card)
                        <article class="br-feature-card">
                            <div class="br-feature-card-top"><span class="br-feature-icon" aria-hidden="true">
                                @switch($index)
                                    @case(0)<svg viewBox="0 0 24 24"><rect x="3.5" y="5" width="17" height="16" rx="2.5"/><path d="M7.5 3v4M16.5 3v4M3.5 10h17M8 14h3M8 17h7"/></svg>@break
                                    @case(1)<svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="17" rx="2.5"/><path d="M8 2.5v4M16 2.5v4M3 9h18M7 13h3M14 13h3M7 17h3"/></svg>@break
                                    @case(2)<svg viewBox="0 0 24 24"><path d="M4 7h16M6 4h12M6 10v10h12V10M9 14h6M9 17h4"/></svg>@break
                                    @case(3)<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.8 20c.5-3.3 2.7-5 6.2-5s5.7 1.7 6.2 5M16 5.5a3.5 3.5 0 0 1 0 6.8M17 15c2.4.5 3.7 2.1 4.2 5"/></svg>@break
                                    @case(4)<svg viewBox="0 0 24 24"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c.5-3.5 2.7-5.2 6.5-5.2s6 1.7 6.5 5.2M17 7h4M19 5v4M17 14h4M17 18h4"/></svg>@break
                                    @default<svg viewBox="0 0 24 24"><rect x="3" y="5" width="18" height="14" rx="2.5"/><path d="M3 10h18M7 15h4M16 15h1"/></svg>
                                @endswitch
                            </span><span class="br-feature-number">0{{ $index + 1 }}</span></div>
                            <div><h3>{{ $card[0] }}</h3><p>{{ $card[1] }}</p></div>
                            <span class="br-feature-arrow" aria-hidden="true">↗</span>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="br-page-section br-feature-process">
            <div class="br-container">
                <div class="br-section-head center"><p class="br-section-kicker">{{ __('public.features.eyebrow') }}</p><h2 class="br-section-title">{{ __('public.features.flow_title') }}</h2></div>
                <div class="br-process-grid">
                    @foreach (__('public.features.steps') as $index => $step)
                        <article class="br-process-step"><span>0{{ $index + 1 }}</span><div><h3>{{ $step[0] }}</h3><p>{{ $step[1] }}</p></div></article>
                    @endforeach
                </div>
            </div>
        </section>

    @elseif ($page === 'solutions')
        <section class="br-page-section br-solutions-section">
            <div class="br-container">
                <div class="br-section-head br-section-head-row">
                    <div><p class="br-section-kicker">{{ __('public.solutions.eyebrow') }}</p><h2 class="br-section-title">{{ __('public.solutions.section_title') }}</h2></div>
                    <p class="br-section-desc">{{ __('public.solutions.section_text') }}</p>
                </div>
                <div class="br-industry-grid">
                    @foreach (__('public.solutions.industries') as $index => $item)
                        <article class="br-industry-card br-industry-{{ $index + 1 }}">
                            <div class="br-industry-top"><span>0{{ $index + 1 }}</span><b aria-hidden="true">{{ ['✳', '＋', '✂', '◈'][$index] ?? '↗' }}</b></div>
                            <div><h3>{{ $item[0] }}</h3><strong>{{ $item[1] }}</strong><p>{{ $item[2] }}</p></div>
                            <span class="br-industry-orbit" aria-hidden="true"></span>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="br-page-section br-solutions-capabilities">
            <div class="br-container br-solutions-capabilities-grid">
                <div><p class="br-section-kicker">{{ __('public.solutions.eyebrow') }}</p><h2 class="br-section-title">{{ __('public.solutions.section_title') }}</h2><p class="br-section-desc">{{ __('public.solutions.section_text') }}</p></div>
                <ul class="br-capabilities">@foreach (__('public.solutions.capabilities') as $item)<li><span aria-hidden="true">✓</span>{{ $item }}</li>@endforeach</ul>
            </div>
        </section>

    @elseif ($page === 'pricing')
        <section class="br-page-section br-pricing-section">
            <div class="br-container">
                <div class="br-section-head br-pricing-intro"><p class="br-section-kicker">{{ __('public.pricing.eyebrow') }}</p><h2 class="br-section-title">{{ app()->getLocale() === 'ar' ? 'تفاصيل الخطة واضحة قبل أن تبدأ.' : 'Know what is included before you begin.' }}</h2><p class="br-section-desc">{{ __('public.pricing.lead') }}</p></div>
                @if ($plans->isEmpty())
                    <div class="br-pricing-empty"><span class="br-pricing-empty-icon">◇</span><p>{{ __('public.pricing.empty') }}</p><a class="br-button-primary" href="{{ route('contact', ['locale' => app()->getLocale()]) }}">{{ __('public.pricing.contact') }} <span aria-hidden="true">↗</span></a></div>
                @else
                    <div class="br-pricing-grid">
                        @foreach ($plans as $plan)
                            @php
                                $planName = data_get($plan->name, app()->getLocale()) ?? data_get($plan->name, 'en') ?? data_get($plan->name, 'ar') ?? 'BookResa';
                                $planDescription = data_get($plan->description, app()->getLocale()) ?? data_get($plan->description, 'en') ?? data_get($plan->description, 'ar') ?? __('public.pricing.default_description');
                                $periodLabel = __('public.pricing.periods.'.$plan->billing_period->value);
                            @endphp
                            <article class="br-pricing-card">
                                <div class="br-pricing-card-top"><span class="br-plan-symbol">B.</span><small>{{ __('public.pricing.eyebrow') }}</small><h3>{{ $planName }}</h3><p>{{ $planDescription }}</p></div>
                                <div class="br-price"><strong>{{ number_format($plan->price_minor / 100, 2) }}</strong><span>{{ $plan->currency }}</span></div>
                                <p class="br-price-period">{{ __('public.pricing.per') }} {{ $periodLabel }}</p>
                                <div class="br-plan-includes"><span>{{ __('public.pricing.modules') }}</span><ul class="br-pricing-features">
                                    @if ($plan->included_customer_limit > 0)<li>{{ number_format($plan->included_customer_limit) }} {{ __('public.pricing.included') }}</li>@endif
                                    @if ($plan->trial_days > 0)<li>{{ $plan->trial_days }} {{ __('public.pricing.trial') }}</li>@endif
                                    @foreach ($plan->modules as $module)
                                        @php $moduleName = data_get($module->name, app()->getLocale()) ?? data_get($module->name, 'en') ?? data_get($module->name, 'ar'); @endphp
                                        @if ($module->is_active && $moduleName)<li>{{ $moduleName }}</li>@endif
                                    @endforeach
                                </ul></div>
                                <a class="br-button-primary" href="{{ route('register', ['locale' => app()->getLocale()]) }}">{{ __('public.pricing.start') }} <span aria-hidden="true">↗</span></a>
                            </article>
                        @endforeach
                    </div>
                @endif
            </div>
        </section>

    @elseif ($page === 'contact')
        <section class="br-page-section br-contact-section">
            <div class="br-container br-contact-layout">
                <section class="br-contact-panel">
                    <div class="br-contact-panel-heading"><p class="br-section-kicker">{{ __('public.contact.eyebrow') }}</p><h2>{{ __('public.contact.form_title') }}</h2><p>{{ __('public.contact.form_text') }}</p></div>
                    @if (session('status'))<div class="br-flash" role="status">{{ session('status') }}</div>@endif
                    @if ($errors->has('contact'))<div class="br-error" role="alert">{{ $errors->first('contact') }}</div>@endif
                    <form method="POST" action="{{ route('contact.store') }}" class="br-contact-form">
                        @csrf
                        <div class="br-form-grid">
                            <div class="br-field"><label for="contact-name">{{ __('public.contact.name') }}</label><input id="contact-name" name="name" autocomplete="name" required maxlength="120" value="{{ old('name') }}" placeholder="{{ __('public.contact.name_ph') }}">@error('name')<small class="br-field-error">{{ $message }}</small>@enderror</div>
                            <div class="br-field"><label for="contact-email">{{ __('public.contact.email') }}</label><input id="contact-email" name="email" type="email" autocomplete="email" required maxlength="254" value="{{ old('email') }}" placeholder="{{ __('public.contact.email_ph') }}">@error('email')<small class="br-field-error">{{ $message }}</small>@enderror</div>
                            <div class="br-field"><label for="contact-phone">{{ __('public.contact.phone') }}</label><input id="contact-phone" name="phone" type="tel" autocomplete="tel" maxlength="40" value="{{ old('phone') }}" placeholder="{{ __('public.contact.phone_ph') }}">@error('phone')<small class="br-field-error">{{ $message }}</small>@enderror</div>
                            <div class="br-field"><label for="contact-subject">{{ __('public.contact.subject') }}</label><input id="contact-subject" name="subject" required minlength="4" maxlength="160" value="{{ old('subject') }}" placeholder="{{ __('public.contact.subject_ph') }}">@error('subject')<small class="br-field-error">{{ $message }}</small>@enderror</div>
                            <div class="br-field full"><label for="contact-message">{{ __('public.contact.message') }}</label><textarea id="contact-message" name="message" required minlength="20" maxlength="6000" placeholder="{{ __('public.contact.message_ph') }}">{{ old('message') }}</textarea>@error('message')<small class="br-field-error">{{ $message }}</small>@enderror</div>
                        </div>
                        <div class="br-honeypot" aria-hidden="true"><label for="contact-website">Website</label><input id="contact-website" name="website" tabindex="-1" autocomplete="off"></div>
                        <div class="br-contact-submit"><p>{{ __('public.contact.note') }}</p><button type="submit" class="br-button-primary">{{ __('public.contact.send') }} <span aria-hidden="true">↗</span></button></div>
                    </form>
                </section>
                <aside class="br-contact-aside">
                    <div class="br-contact-aside-card br-contact-aside-primary"><span class="br-contact-aside-icon">✉</span><p class="br-section-kicker">{{ __('public.contact.email_title') }}</p><h3>{{ __('public.contact.email_text') }}</h3>
                        @if ($supportEmail)<a href="mailto:{{ $supportEmail }}">{{ $supportEmail }} <span aria-hidden="true">↗</span></a>@else<p class="br-contact-unset">{{ __('public.contact.email_unset') }}</p>@endif
                    </div>
                    <div class="br-contact-aside-card"><span class="br-contact-aside-icon">↗</span><p class="br-section-kicker">{{ __('public.contact.existing_title') }}</p><h3>{{ __('public.contact.existing_title') }}</h3><p>{{ __('public.contact.existing_text') }}</p><a href="{{ route('login') }}">{{ __('public.contact.existing_link') }} <span aria-hidden="true">↗</span></a></div>
                    <div class="br-contact-aside-note"><span>BR.</span><p>{{ app()->getLocale() === 'ar' ? 'كل محادثة تبدأ بفهم احتياج نشاطك.' : 'Every good conversation starts by understanding your business.' }}</p></div>
                </aside>
            </div>
        </section>
    @endif

    @if (in_array($page, ['about', 'features', 'solutions'], true))
        <section class="br-page-section br-marketing-cta-section">
            <div class="br-container"><div class="br-cta"><div><p>{{ app()->getLocale() === 'ar' ? 'الخطوة التالية' : 'THE NEXT STEP' }}</p>
                @if ($page === 'about')<h2>{{ __('public.about.cta') }}</h2><span>{{ __('public.about.cta_text') }}</span><a class="br-button-light" href="{{ route('features', ['locale' => app()->getLocale()]) }}">{{ __('public.about.cta_button') }} ↗</a>
                @elseif ($page === 'features')<h2>{{ __('public.features.cta') }}</h2><span>{{ __('public.features.cta_text') }}</span><a class="br-button-light" href="{{ route('register', ['locale' => app()->getLocale()]) }}">{{ __('public.features.cta_button') }} ↗</a>
                @else<h2>{{ __('public.solutions.cta') }}</h2><span>{{ __('public.solutions.cta_text') }}</span><a class="br-button-light" href="{{ route('contact', ['locale' => app()->getLocale()]) }}">{{ __('public.solutions.cta_button') }} ↗</a>@endif
            </div></div></div>
        </section>
    @endif
</main>
@endsection

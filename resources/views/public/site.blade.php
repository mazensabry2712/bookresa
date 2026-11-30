@extends('layouts.public')
@if($page==='about')
@section('seo_title',__('public.about.meta_title'))
@section('seo_description',__('public.about.meta_description'))
@elseif($page==='features')
@section('seo_title',__('public.features.meta_title'))
@section('seo_description',__('public.features.meta_description'))
@elseif($page==='solutions')
@section('seo_title',__('public.solutions.meta_title'))
@section('seo_description',__('public.solutions.meta_description'))
@elseif($page==='pricing')
@section('seo_title',__('public.pricing.meta_title'))
@section('seo_description',__('public.pricing.meta_description'))
@elseif($page==='contact')
@section('seo_title',__('public.contact.meta_title'))
@section('seo_description',__('public.contact.meta_description'))
@endif
@section('content')
<main class="br-content-page">
@if($page==='about')
<section class="br-page-hero"><div class="br-container br-page-hero-grid">
<div><p class="br-page-eyebrow">{{__('public.about.eyebrow')}}</p><h1 class="br-page-title">{{__('public.about.title')}}</h1><p class="br-page-lead">{{__('public.about.lead')}}</p></div>
<aside class="br-page-aside"><small>{{__('public.about.eyebrow')}}</small><h2>{{__('public.about.aside')}}</h2><p>{{__('public.about.aside_text')}}</p></aside>
</div></section>
<section class="br-page-section"><div class="br-container">
<div class="br-section-head"><p class="br-section-kicker">{{__('public.about.section')}}</p><h2 class="br-section-title">{{__('public.about.section_title')}}</h2><p class="br-section-desc">{{__('public.about.section_text')}}</p></div>
<div class="br-card-grid">@foreach(__('public.about.cards') as $card)<article class="br-info-card"><span class="br-card-number">{{$card[0]}}</span><h3>{{$card[1]}}</h3><p>{{$card[2]}}</p></article>@endforeach</div>
</div></section>
<section class="br-page-section is-muted"><div class="br-container br-split">
<div><p class="br-section-kicker">{{__('public.about.eyebrow')}}</p><h2 class="br-section-title">{{__('public.about.principles_title')}}</h2></div>
<div class="br-principles">@foreach(__('public.about.principles') as $index=>$item)<article class="br-principle"><b>{{str_pad((string)($index+1),2,'0',STR_PAD_LEFT)}}</b><div><h3>{{$item[0]}}</h3><p>{{$item[1]}}</p></div></article>@endforeach</div>
</div></section>
<section class="br-page-section"><div class="br-container"><div class="br-section-head"><h2 class="br-section-title">{{__('public.about.audience_title')}}</h2><p class="br-section-desc">{{__('public.about.audience_text')}}</p><div class="br-tags">@foreach(__('public.about.audiences') as $item)<span>{{$item}}</span>@endforeach</div></div></div></section>
<section class="br-page-section" style="padding-top:0"><div class="br-container"><div class="br-cta"><div><h2>{{__('public.about.cta')}}</h2><p>{{__('public.about.cta_text')}}</p></div><a class="br-button-light" href="{{route('features')}}">{{__('public.about.cta_button')}} ↗</a></div></div></section>
@elseif($page==='features')
<section class="br-page-hero"><div class="br-container br-page-hero-grid">
<div><p class="br-page-eyebrow">{{__('public.features.eyebrow')}}</p><h1 class="br-page-title">{{__('public.features.title')}}</h1><p class="br-page-lead">{{__('public.features.lead')}}</p></div>
<aside class="br-page-aside"><small>BookResa</small><h2>{{__('public.features.flow_title')}}</h2><p>{{__('public.about.aside_text')}}</p></aside>
</div></section>
<section class="br-page-section"><div class="br-container"><div class="br-card-grid">@foreach(__('public.features.cards') as $index=>$card)<article class="br-info-card"><span class="br-card-number">{{str_pad((string)($index+1),2,'0',STR_PAD_LEFT)}}</span><h3>{{$card[0]}}</h3><p>{{$card[1]}}</p></article>@endforeach</div></div></section>
<section class="br-page-section is-muted"><div class="br-container"><div class="br-section-head center"><h2 class="br-section-title">{{__('public.features.flow_title')}}</h2></div><div class="br-flow">@foreach(__('public.features.steps') as $index=>$step)<article><b>{{str_pad((string)($index+1),2,'0',STR_PAD_LEFT)}}</b><h3>{{$step[0]}}</h3><p>{{$step[1]}}</p></article>@endforeach</div></div></section>
<section class="br-page-section" style="padding-top:0"><div class="br-container"><div class="br-cta"><div><h2>{{__('public.features.cta')}}</h2><p>{{__('public.features.cta_text')}}</p></div><a class="br-button-light" href="{{route('register')}}">{{__('public.features.cta_button')}} ↗</a></div></div></section>
@elseif($page==='solutions')
<section class="br-page-hero"><div class="br-container br-page-hero-grid">
<div><p class="br-page-eyebrow">{{__('public.solutions.eyebrow')}}</p><h1 class="br-page-title">{{__('public.solutions.title')}}</h1><p class="br-page-lead">{{__('public.solutions.lead')}}</p></div>
<aside class="br-page-aside"><small>BookResa</small><h2>{{__('public.solutions.section_title')}}</h2><p>{{__('public.solutions.section_text')}}</p></aside>
</div></section>
<section class="br-page-section"><div class="br-container br-solution-grid">@foreach(__('public.solutions.industries') as $item)<article class="br-solution"><small>{{$item[0]}}</small><h3>{{$item[1]}}</h3><p>{{$item[2]}}</p></article>@endforeach</div></section>
<section class="br-page-section is-muted"><div class="br-container br-split"><div><h2 class="br-section-title">{{__('public.solutions.section_title')}}</h2><p class="br-section-desc">{{__('public.solutions.section_text')}}</p></div><ul class="br-capabilities">@foreach(__('public.solutions.capabilities') as $item)<li>{{$item}}</li>@endforeach</ul></div></section>
<section class="br-page-section" style="padding-top:0"><div class="br-container"><div class="br-cta"><div><h2>{{__('public.solutions.cta')}}</h2><p>{{__('public.solutions.cta_text')}}</p></div><a class="br-button-light" href="{{route('contact')}}">{{__('public.solutions.cta_button')}} ↗</a></div></div></section>
@elseif($page==='pricing')
<section class="br-page-hero"><div class="br-container br-page-hero-grid">
<div><p class="br-page-eyebrow">{{__('public.pricing.eyebrow')}}</p><h1 class="br-page-title">{{__('public.pricing.title')}}</h1><p class="br-page-lead">{{__('public.pricing.lead')}}</p></div>
<aside class="br-page-aside"><small>BookResa</small><h2>{{__('public.pricing.title')}}</h2><p>{{__('public.pricing.lead')}}</p></aside>
</div></section>
<section class="br-page-section"><div class="br-container">
@if($plans->isEmpty())
<div class="br-pricing-empty"><p>{{__('public.pricing.empty')}}</p><a class="br-button-primary" href="{{route('contact',['locale'=>app()->getLocale()])}}">{{__('public.pricing.contact')}} ↗</a></div>
@else
<div class="br-pricing-grid">
@foreach($plans as $plan)
@php
$planName=data_get($plan->name,app()->getLocale()) ?? data_get($plan->name,'en') ?? data_get($plan->name,'ar') ?? 'BookResa';
$planDescription=data_get($plan->description,app()->getLocale()) ?? data_get($plan->description,'en') ?? data_get($plan->description,'ar') ?? __('public.pricing.default_description');
$periodLabel=__('public.pricing.periods.'.$plan->billing_period->value);
@endphp
<article class="br-pricing-card">
<div class="br-pricing-card-top"><span>{{__('public.pricing.eyebrow')}}</span><h2>{{$planName}}</h2><p>{{$planDescription}}</p></div>
<div class="br-price"><strong>{{number_format($plan->price_minor/100,2)}}</strong><span>{{$plan->currency}}</span></div>
<p class="br-price-period">{{__('public.pricing.per')}} {{$periodLabel}}</p>
<ul class="br-pricing-features">
@if($plan->included_customer_limit>0)<li>{{number_format($plan->included_customer_limit)}} {{__('public.pricing.included')}}</li>@endif
@if($plan->trial_days>0)<li>{{$plan->trial_days}} {{__('public.pricing.trial')}}</li>@endif
@foreach($plan->modules as $module)
@php $moduleName=data_get($module->name,app()->getLocale()) ?? data_get($module->name,'en') ?? data_get($module->name,'ar'); @endphp
@if($module->is_active && $moduleName)<li>{{$moduleName}}</li>@endif
@endforeach
</ul>
<a class="br-button-primary" href="{{route('register',['locale'=>app()->getLocale()])}}">{{__('public.pricing.start')}} ↗</a>
</article>
@endforeach
</div>
@endif
</div></section>
@elseif($page==='contact')
<section class="br-page-hero"><div class="br-container br-page-hero-grid">
<div><p class="br-page-eyebrow">{{__('public.contact.eyebrow')}}</p><h1 class="br-page-title">{{__('public.contact.title')}}</h1><p class="br-page-lead">{{__('public.contact.lead')}}</p></div>
<aside class="br-page-aside"><small>{{__('public.contact.email_title')}}</small><h2>{{__('public.contact.email_text')}}</h2><p>{{$supportEmail ?: __('public.contact.email_unset')}}</p></aside>
</div></section>
<section class="br-page-section"><div class="br-container br-contact-grid">
<section class="br-contact-panel"><h2>{{__('public.contact.form_title')}}</h2><p>{{__('public.contact.form_text')}}</p>
@if(session('status'))<div class="br-flash" role="status">{{session('status')}}</div>@endif
@if($errors->has('contact'))<div class="br-error" role="alert">{{$errors->first('contact')}}</div>@endif
<form method="POST" action="{{route('contact.store')}}" class="br-contact-form">@csrf
<div class="br-form-grid">
<div class="br-field"><label for="contact-name">{{__('public.contact.name')}}</label><input id="contact-name" name="name" autocomplete="name" required maxlength="120" value="{{old('name')}}" placeholder="{{__('public.contact.name_ph')}}">@error('name')<small class="br-field-error">{{$message}}</small>@enderror</div>
<div class="br-field"><label for="contact-email">{{__('public.contact.email')}}</label><input id="contact-email" name="email" type="email" autocomplete="email" required maxlength="254" value="{{old('email')}}" placeholder="{{__('public.contact.email_ph')}}">@error('email')<small class="br-field-error">{{$message}}</small>@enderror</div>
<div class="br-field"><label for="contact-phone">{{__('public.contact.phone')}}</label><input id="contact-phone" name="phone" type="tel" autocomplete="tel" maxlength="40" value="{{old('phone')}}" placeholder="{{__('public.contact.phone_ph')}}">@error('phone')<small class="br-field-error">{{$message}}</small>@enderror</div>
<div class="br-field"><label for="contact-subject">{{__('public.contact.subject')}}</label><input id="contact-subject" name="subject" required minlength="4" maxlength="160" value="{{old('subject')}}" placeholder="{{__('public.contact.subject_ph')}}">@error('subject')<small class="br-field-error">{{$message}}</small>@enderror</div>
<div class="br-field full"><label for="contact-message">{{__('public.contact.message')}}</label><textarea id="contact-message" name="message" required minlength="20" maxlength="6000" placeholder="{{__('public.contact.message_ph')}}">{{old('message')}}</textarea>@error('message')<small class="br-field-error">{{$message}}</small>@enderror</div>
</div>
<div class="br-honeypot" aria-hidden="true"><label for="contact-website">Website</label><input id="contact-website" name="website" tabindex="-1" autocomplete="off"></div>
<button type="submit" class="br-button-primary">{{__('public.contact.send')}} ↗</button><p class="br-contact-note">{{__('public.contact.note')}}</p>
</form></section>
<aside class="br-contact-side">
<div class="br-contact-side-card"><small>{{__('public.contact.email_title')}}</small><h3>{{__('public.contact.email_text')}}</h3>@if($supportEmail)<a href="mailto:{{$supportEmail}}">{{$supportEmail}}</a>@else<p>{{__('public.contact.email_unset')}}</p>@endif</div>
<div class="br-contact-side-card"><small>{{__('public.contact.existing_title')}}</small><h3>{{__('public.contact.existing_title')}}</h3><p>{{__('public.contact.existing_text')}}</p><a href="{{route('login')}}">{{__('public.contact.existing_link')}} ↗</a></div>
</aside>
</div></section>
@endif
</main>
@endsection

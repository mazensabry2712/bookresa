<style>
.br-public-page{--p:#f6f5f1;--s:#fff;--ink:#17233d;--muted:#69758a;--line:rgba(23,35,61,.12);--indigo:#6366f1;background:var(--p);color:var(--ink)}
.dark .br-public-page{--p:#0b1220;--s:#111d32;--ink:#f6f8fc;--muted:#9aa9bf;--line:rgba(226,232,240,.12)}
.br-content-page{background:var(--p);color:var(--ink);overflow:hidden}
.br-site-header{position:sticky;top:0;z-index:50;border-bottom:1px solid var(--line);background:color-mix(in srgb,var(--p) 90%,transparent);backdrop-filter:blur(18px)}
.br-header-inner{width:min(100% - 40px,1320px);min-height:78px;margin:auto;display:flex;align-items:center;gap:24px}
.br-site-brand{position:relative;display:flex;width:150px;height:52px;flex:0 0 auto;align-items:center;overflow:hidden}
.br-site-brand img,.br-footer-brand img{width:100%;height:auto;display:block}
.br-logo-dark{display:none!important}.dark .br-logo-light{display:none!important}.dark .br-logo-dark{display:block!important}
.br-primary-nav{flex:1;align-items:center;justify-content:center;gap:clamp(12px,1.8vw,24px)}
.br-primary-nav a{color:var(--muted);font-size:13px;font-weight:750;text-decoration:none;white-space:nowrap}
.br-primary-nav a:hover,.br-primary-nav a[aria-current=page]{color:var(--ink)}
.br-header-actions{align-items:center;gap:12px;flex:0 0 auto}
.br-login-link{padding:10px 4px;color:var(--ink);font-size:13px;font-weight:800;text-decoration:none}
.br-header-cta,.br-button-primary{display:inline-flex;min-height:46px;align-items:center;justify-content:center;gap:10px;border:1px solid #182541;border-radius:999px;padding:0 21px;background:#182541;color:#fff!important;box-shadow:0 8px 18px #111e3424;font-size:13px;font-weight:800;text-decoration:none;transition:transform .2s,box-shadow .2s}
.br-header-cta:hover,.br-button-primary:hover{transform:translateY(-2px);box-shadow:0 14px 28px #111e3433}
.br-mobile-toggle{width:44px;height:44px;display:inline-flex;align-items:center;justify-content:center;border:1px solid var(--line);border-radius:50%;background:var(--s);color:var(--ink)}
.br-mobile-menu{border-top:1px solid var(--line);background:var(--p)}.br-mobile-menu:not(.hidden){display:block}
.br-mobile-menu-inner{width:min(100% - 36px,1320px);margin:auto;padding-block:18px 22px}.br-mobile-nav{display:grid;gap:4px}
.br-mobile-nav a{border-radius:12px;padding:13px 14px;color:var(--ink);font-size:14px;font-weight:750;text-decoration:none}
.br-mobile-menu-bottom{display:flex;flex-wrap:wrap;justify-content:space-between;gap:16px;margin-top:16px;border-top:1px solid var(--line);padding-top:16px}
.br-site-footer{border-top:1px solid var(--line);background:var(--p)}.br-footer-main,.br-footer-bottom{width:min(100% - 40px,1280px);margin:auto}
.br-footer-main.br-footer-columns{display:grid;grid-template-columns:minmax(220px,1.7fr) repeat(3,minmax(130px,1fr));gap:32px;padding-block:48px 42px}
.br-footer-brand{display:inline-flex;width:142px;height:40px;align-items:center;overflow:hidden}.br-footer-brand-block p{margin-top:12px;color:var(--muted);font-size:12px;line-height:1.9}
.br-footer-group{display:grid;justify-items:start;gap:13px}.br-footer-group h2{margin:0 0 3px;color:var(--ink);font-size:12px;font-weight:850}
.br-footer-group a{color:var(--muted);font-size:12px;font-weight:650;text-decoration:none}.br-footer-group a:hover{color:var(--indigo)}
.br-footer-bottom{display:flex;justify-content:space-between;gap:16px;border-top:1px solid var(--line);padding-block:17px;color:var(--muted);font-size:11px}.br-footer-note{color:var(--indigo);font-weight:750}
.br-page-hero{position:relative;isolation:isolate;overflow:hidden;padding-block:clamp(72px,9vw,126px);background:radial-gradient(ellipse at 78% 8%,#6366f155,transparent 34%),radial-gradient(ellipse at 5% 100%,#ff7a6622,transparent 30%),#101b31;color:#fff}
.br-page-hero:before{position:absolute;z-index:-1;inset:0;background-image:linear-gradient(#ffffff09 1px,transparent 1px),linear-gradient(90deg,#ffffff09 1px,transparent 1px);background-size:56px 56px;content:"";opacity:.45;mask-image:linear-gradient(#000,transparent 92%)}
.br-page-hero-grid{display:grid;grid-template-columns:minmax(0,1.2fr) minmax(300px,.8fr);align-items:center;gap:clamp(40px,7vw,100px)}
.br-page-eyebrow{display:inline-flex;align-items:center;gap:10px;margin:0 0 22px;color:#c4c9ff;font-size:11px;font-weight:850;letter-spacing:.14em;text-transform:uppercase}
[dir=rtl] .br-page-eyebrow{letter-spacing:0}.br-page-eyebrow:before{width:7px;height:7px;border-radius:50%;background:#ff8d79;content:"";box-shadow:0 0 0 5px #ff8d791f}
.br-page-title{max-width:830px;margin:0;color:#fff;font-size:clamp(38px,5.4vw,70px);font-weight:850;letter-spacing:-.055em;line-height:1.08}
[dir=rtl] .br-page-title{letter-spacing:0;line-height:1.3}
.br-page-lead{max-width:690px;margin:24px 0 0;color:#f1f5ffc2;font-size:clamp(15px,1.35vw,18px);line-height:1.9}
.br-page-aside{position:relative;border:1px solid #ffffff25;border-radius:26px;padding:clamp(26px,3.2vw,40px);background:linear-gradient(145deg,#ffffff1c,#ffffff08);box-shadow:0 28px 80px #0003;backdrop-filter:blur(14px)}
.br-page-aside small{display:block;margin-bottom:27px;color:#b8c0ff;font-size:11px;font-weight:850;letter-spacing:.12em;text-transform:uppercase}
.br-page-aside h2{margin:0;color:#fff;font-size:clamp(23px,2.5vw,32px);font-weight:800;line-height:1.35}
.br-page-aside p{margin:15px 0 0;color:#f1f5ffb8;font-size:14px;line-height:1.9}
.br-page-section{padding-block:clamp(64px,8vw,104px)}.br-page-section.is-muted{background:var(--s)}
.br-section-head{max-width:760px;margin-bottom:40px}.br-section-head.center{text-align:center;margin-inline:auto}
.br-section-kicker{margin:0 0 12px;color:var(--indigo);font-size:11px;font-weight:900;letter-spacing:.12em;text-transform:uppercase}
.br-section-title{margin:0;color:var(--ink);font-size:clamp(29px,3.5vw,44px);font-weight:850;letter-spacing:-.04em;line-height:1.2}
[dir=rtl] .br-section-title{letter-spacing:0;line-height:1.4}.br-section-desc{margin:16px 0 0;color:var(--muted);font-size:15px;line-height:1.9}
.br-card-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px}
.br-info-card{min-height:220px;border:1px solid var(--line);border-radius:20px;padding:27px;background:var(--s);box-shadow:0 14px 42px #121e3409;transition:transform .2s,box-shadow .2s}
.br-info-card:hover{transform:translateY(-4px);box-shadow:0 22px 52px #121e3414}
.br-card-number{display:block;margin-bottom:32px;color:var(--indigo);font-size:11px;font-weight:900}
.br-info-card h3{margin:0;color:var(--ink);font-size:18px;font-weight:850}.br-info-card p{margin:12px 0 0;color:var(--muted);font-size:13px;line-height:1.85}
.br-principles{display:grid;border-top:1px solid var(--line)}.br-principle{display:grid;grid-template-columns:36px 1fr;gap:16px;padding-block:18px;border-bottom:1px solid var(--line)}
.br-principle b{color:#ff7a66;font-size:11px}.br-principle h3{margin:0;color:var(--ink);font-size:15px;font-weight:850}.br-principle p{margin:6px 0 0;color:var(--muted);font-size:13px;line-height:1.8}
.br-split{display:grid;grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);align-items:center;gap:clamp(36px,7vw,92px)}
.br-tags{display:flex;flex-wrap:wrap;gap:10px;margin-top:22px}.br-tags span{border:1px solid var(--line);border-radius:999px;padding:10px 14px;background:var(--s);font-size:12px;font-weight:750}
.br-flow{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));border:1px solid var(--line);border-radius:22px;background:var(--s);overflow:hidden}
.br-flow article{padding:27px}.br-flow article+article{border-inline-start:1px solid var(--line)}
.br-flow b{display:block;margin-bottom:22px;color:#ff7a66;font-size:11px}.br-flow h3{margin:0;color:var(--ink);font-size:16px;font-weight:850}.br-flow p{margin:8px 0 0;color:var(--muted);font-size:13px;line-height:1.8}
.br-cta{display:flex;align-items:center;justify-content:space-between;gap:26px;border-radius:26px;padding:clamp(28px,4vw,48px);background:radial-gradient(circle at 90% 0%,#6366f13d,transparent 34%),#101b31;color:#fff}
.br-cta h2{max-width:660px;margin:0;color:#fff;font-size:clamp(24px,3vw,38px);font-weight:850;line-height:1.3}
.br-cta p{max-width:620px;margin:12px 0 0;color:#f1f5ffb8;font-size:13px;line-height:1.85}
.br-button-light{display:inline-flex;min-height:46px;align-items:center;justify-content:center;gap:10px;flex:0 0 auto;border:1px solid #ffffff40;border-radius:999px;padding:0 21px;color:#fff!important;background:#ffffff12;font-size:13px;font-weight:850;text-decoration:none}
.br-solution-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.br-solution{position:relative;min-height:225px;overflow:hidden;border:1px solid var(--line);border-radius:22px;padding:clamp(24px,3vw,34px);background:var(--s)}
.br-solution small{display:block;margin-bottom:20px;color:var(--indigo);font-size:11px;font-weight:900}.br-solution h3{max-width:380px;margin:0;color:var(--ink);font-size:21px;font-weight:850}
.br-solution p{position:relative;z-index:1;max-width:430px;margin:12px 0 0;color:var(--muted);font-size:13px;line-height:1.85}
.br-capabilities{display:grid;gap:14px;margin:20px 0 0;padding:0;list-style:none}.br-capabilities li{display:flex;gap:12px;color:var(--ink);font-size:14px;font-weight:750}
.br-capabilities li:before{content:"✓";display:grid;width:22px;height:22px;flex:0 0 auto;place-items:center;border-radius:50%;background:#16a37a1f;color:#16a37a}
.br-pricing-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr));gap:20px;align-items:stretch}
.br-pricing-card{display:flex;min-height:100%;flex-direction:column;border:1px solid var(--line);border-radius:24px;padding:clamp(24px,3vw,34px);background:var(--s);box-shadow:0 18px 50px #111e3410}
.br-pricing-card-top>span{color:var(--indigo);font-size:10px;font-weight:900;letter-spacing:.12em;text-transform:uppercase}
.br-pricing-card h2{margin:15px 0 0;color:var(--ink);font-size:24px;font-weight:850}
.br-pricing-card-top p{min-height:54px;margin:10px 0 0;color:var(--muted);font-size:13px;line-height:1.8}
.br-price{display:flex;align-items:baseline;gap:9px;margin-top:28px;color:var(--ink)}
.br-price strong{font-size:clamp(34px,4vw,46px);font-weight:900;letter-spacing:-.04em}
.br-price span{color:var(--muted);font-size:13px;font-weight:800}
.br-price-period{margin:4px 0 0;color:var(--muted);font-size:12px}
.br-pricing-features{display:grid;gap:13px;margin:24px 0 28px;padding:22px 0 0;border-top:1px solid var(--line);list-style:none}
.br-pricing-features li{display:flex;gap:10px;color:var(--ink);font-size:13px;line-height:1.6}
.br-pricing-features li:before{content:'✓';color:#16a37a;font-weight:900}
.br-pricing-card .br-button-primary{margin-top:auto}
.br-pricing-empty{max-width:680px;margin:auto;border:1px solid var(--line);border-radius:22px;padding:38px;background:var(--s);text-align:center}
.br-pricing-empty p{margin:0 0 20px;color:var(--muted);font-size:15px;line-height:1.8}
.br-contact-grid{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(280px,.85fr);gap:22px;align-items:start}
.br-contact-panel,.br-contact-side-card{border:1px solid var(--line);border-radius:23px;padding:clamp(24px,3.5vw,42px);background:var(--s);box-shadow:0 18px 55px #121e340b}
.br-contact-panel h2{margin:0;color:var(--ink);font-size:23px;font-weight:850}.br-contact-panel>p{margin:10px 0 25px;color:var(--muted);font-size:13px;line-height:1.85}
.br-contact-form{display:grid;gap:17px}.br-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:15px}.br-field{display:grid;gap:8px;min-width:0}
.br-field.full{grid-column:1/-1}.br-field label{color:var(--ink);font-size:12px;font-weight:800}
.br-field input,.br-field textarea{width:100%;min-height:48px;border:1px solid var(--line);border-radius:12px;padding:12px 14px;background:var(--p);color:var(--ink);font:inherit;font-size:13px}
.br-field textarea{min-height:145px;resize:vertical;line-height:1.75}.br-field input:focus,.br-field textarea:focus{outline:2px solid #6366f155;border-color:var(--indigo)}
.br-field-error{color:#d94841;font-size:11px;font-weight:700}.br-contact-note{color:var(--muted);font-size:11px;line-height:1.75}
.br-honeypot{position:absolute!important;inset-inline-start:-10000px!important;width:1px!important;height:1px!important;overflow:hidden!important}
.br-contact-side{display:grid;gap:16px}.br-contact-side-card{padding:24px}.br-contact-side-card small{display:block;margin-bottom:17px;color:var(--indigo);font-size:10px;font-weight:900;text-transform:uppercase}
.br-contact-side-card h3{margin:0;color:var(--ink);font-size:16px;font-weight:850}.br-contact-side-card p{margin:9px 0 0;color:var(--muted);font-size:12px;line-height:1.85}
.br-contact-side-card a{display:inline-block;margin-top:13px;color:var(--indigo);font-size:13px;font-weight:800;text-decoration:none;overflow-wrap:anywhere}
.br-flash{margin-bottom:16px;border:1px solid #16a37a55;border-radius:12px;padding:13px;background:#16a37a12;color:#138260;font-size:13px}
.br-error{margin-bottom:16px;color:#c43d38;font-size:13px}
@media(max-width:900px){.br-header-inner{gap:14px}.br-site-brand{width:132px}.br-footer-main.br-footer-columns{grid-template-columns:repeat(2,minmax(0,1fr));gap:28px}.br-page-hero-grid,.br-split,.br-contact-grid{grid-template-columns:1fr}.br-card-grid{grid-template-columns:repeat(2,minmax(0,1fr))}}
@media(max-width:640px){.br-header-inner{width:calc(100% - 28px);min-height:68px}.br-footer-main,.br-footer-bottom{width:calc(100% - 32px)}.br-footer-main.br-footer-columns{gap:24px 12px;padding-block:34px}.br-footer-bottom{flex-direction:column}.br-page-hero{padding-block:64px 72px}.br-page-title{font-size:clamp(35px,10vw,48px)}.br-page-lead{font-size:14px}.br-card-grid,.br-flow,.br-solution-grid,.br-pricing-grid{grid-template-columns:1fr}.br-flow article+article{border-inline-start:0;border-top:1px solid var(--line)}.br-cta{align-items:flex-start;flex-direction:column}.br-form-grid{grid-template-columns:1fr}.br-field.full{grid-column:auto}}
@media(prefers-reduced-motion:reduce){.br-info-card,.br-header-cta,.br-button-primary{transition:none}.br-info-card:hover,.br-header-cta:hover,.br-button-primary:hover{transform:none}}

/* Premium public marketing system */
.br-marketing-page{--p:#f6f5f1;--s:#fff;--ink:#17233d;--muted:#626f83;--line:rgba(23,35,61,.12);--indigo:#4f51c9;--coral:#ff7a66;--teal:#16a37a;--type-caption:12px;--type-small:14px;--type-body:16px;--type-subheading:20px;color:var(--ink);background:var(--p);font-family:var(--font-sans),"Noto Sans Arabic",Tahoma,sans-serif}
.dark .br-marketing-page{--p:#0b1220;--s:#111d32;--ink:#f6f8fc;--muted:#9aa9bf;--line:rgba(226,232,240,.12)}
.br-marketing-page *,.br-marketing-page *:before,.br-marketing-page *:after{box-sizing:border-box}
.br-marketing-page .br-container{width:min(100% - 48px,1280px);margin-inline:auto}
.br-marketing-page .br-site-header{border-color:var(--line);background:color-mix(in srgb,var(--p) 91%,transparent);box-shadow:0 8px 30px #121e3409;backdrop-filter:blur(20px)}
.br-marketing-page .br-header-inner{min-height:82px;gap:clamp(15px,2vw,28px)}
.br-marketing-page .br-site-brand{width:158px;height:54px}
.br-marketing-page .br-primary-nav{gap:clamp(12px,1.55vw,23px)}
.br-marketing-page .br-primary-nav a{position:relative;padding-block:12px;color:var(--muted);font-size:12px;font-weight:750;transition:color .2s}
.br-marketing-page .br-primary-nav a:after{position:absolute;inset-inline:0;bottom:3px;height:2px;border-radius:2px;background:var(--coral);content:"";transform:scaleX(0);transition:transform .2s}
.br-marketing-page .br-primary-nav a:hover,.br-marketing-page .br-primary-nav a[aria-current=page]{color:var(--ink)}
.br-marketing-page .br-primary-nav a:hover:after,.br-marketing-page .br-primary-nav a[aria-current=page]:after{transform:scaleX(1)}
.br-marketing-page .br-header-cta,.br-marketing-page .br-button-primary{min-height:48px;border:1px solid #182541;border-radius:12px;padding-inline:22px;background:#182541;box-shadow:0 9px 22px #111e3429;font-size:13px;transition:transform .2s,box-shadow .2s,background .2s}
.br-marketing-page .br-header-cta:hover,.br-marketing-page .br-button-primary:hover{transform:translateY(-2px);background:#26385d;box-shadow:0 15px 30px #111e3438}
.br-marketing-page .br-mobile-toggle{border-radius:13px}
.br-marketing-page .br-mobile-menu{box-shadow:0 20px 35px #121e3414}
.br-marketing-page .br-mobile-nav a[aria-current=page]{background:color-mix(in srgb,var(--indigo) 10%,var(--s));color:var(--indigo)}
.br-marketing-page .br-site-footer{border-color:var(--line);background:var(--s)}
.br-marketing-page .br-footer-main.br-footer-columns{padding-block:62px 50px}
.br-marketing-page .br-footer-brand{width:154px;height:44px}
.br-marketing-page .br-footer-brand-block p{max-width:290px;font-size:13px;line-height:1.95}
.br-marketing-page .br-footer-group h2{margin-bottom:7px;font-size:12px;letter-spacing:.04em}
.br-marketing-page .br-footer-group a{font-size:13px;transition:color .18s,transform .18s}
.br-marketing-page .br-footer-group a:hover{transform:translateX(2px)}
[dir=rtl] .br-marketing-page .br-footer-group a:hover{transform:translateX(-2px)}
.br-marketing-page .br-footer-bottom{padding-block:20px;font-size:11px}
.br-marketing-hero{position:relative;isolation:isolate;overflow:hidden;background:radial-gradient(ellipse at 82% 12%,#6366f153,transparent 32%),radial-gradient(ellipse at 8% 100%,#ff7a6624,transparent 32%),#101b31;color:#fff}
.br-marketing-hero:before{position:absolute;z-index:-1;inset:0;background-image:linear-gradient(#ffffff09 1px,transparent 1px),linear-gradient(90deg,#ffffff09 1px,transparent 1px);background-size:58px 58px;content:"";opacity:.42;mask-image:linear-gradient(#000,transparent 90%)}
.br-marketing-hero:after{position:absolute;z-index:-1;top:-370px;inset-inline-end:-230px;width:760px;height:760px;border:1px solid #ffffff11;border-radius:50%;box-shadow:0 0 0 72px #ffffff05,0 0 0 144px #ffffff04,0 0 0 216px #ffffff02;content:""}
.br-marketing-hero-grid{position:relative;display:grid;grid-template-columns:minmax(0,.92fr) minmax(0,1.08fr);align-items:center;gap:clamp(36px,5vw,82px);min-height:590px;padding-block:clamp(68px,7.5vw,104px)}
.br-marketing-copy{position:relative;z-index:2;max-width:620px}
.br-marketing-page .br-page-eyebrow{display:inline-flex;align-items:center;gap:11px;margin:0 0 23px;color:#b9c1ff;font-size:10px;font-weight:850;letter-spacing:.15em;line-height:1.7;text-transform:uppercase}
.br-marketing-page .br-page-eyebrow:before{width:7px;height:7px;border-radius:50%;background:var(--coral);box-shadow:0 0 0 5px #ff7a6624,0 0 20px #ff7a6661;content:""}
[dir=rtl] .br-marketing-page .br-page-eyebrow{letter-spacing:0}
.br-marketing-page .br-page-title{max-width:690px;margin:0;color:#fff;font-size:clamp(40px,5.1vw,72px);font-weight:850;letter-spacing:-.06em;line-height:1.06;text-wrap:balance}
[dir=rtl] .br-marketing-page .br-page-title{letter-spacing:0;line-height:1.32}
.br-marketing-page .br-page-lead{max-width:570px;margin:25px 0 0;color:#c4cddd;font-size:clamp(15px,1.3vw,17px);line-height:2}
.br-marketing-actions{display:flex;flex-wrap:wrap;gap:12px;margin-top:31px}
.br-marketing-page .br-marketing-actions .br-button-primary{min-height:52px;border-color:#fff;background:#fff;color:#17233d!important;box-shadow:0 12px 28px #00000029}
.br-marketing-page .br-marketing-actions .br-button-primary:hover{background:#f1f2ff}
.br-marketing-page .br-marketing-actions .br-button-primary span{font-size:17px}
.br-hero-art{position:relative;display:flex;min-width:0;min-height:430px;align-items:center;justify-content:center;isolation:isolate}
.br-hero-art:before{position:absolute;z-index:-1;width:min(78%,390px);aspect-ratio:1;border:1px solid #ffffff20;border-radius:50%;box-shadow:0 0 0 35px #ffffff06,0 0 0 70px #ffffff05,0 0 0 105px #ffffff03;content:""}
.br-art-window,.br-art-dashboard,.br-art-calendar,.br-art-plan-stack,.br-art-conversation{position:relative;width:min(100%,490px);border:1px solid #ffffff33;border-radius:23px;background:#fbfcff;box-shadow:0 38px 95px #00000057,0 8px 24px #00000024;color:#18233b}
.br-art-window{overflow:hidden;transform:perspective(1100px) rotateY(-5deg) rotateX(2deg) rotate(-1deg)}
[dir=rtl] .br-art-window{transform:perspective(1100px) rotateY(5deg) rotateX(2deg) rotate(1deg)}
.br-art-window-head{display:flex;min-height:53px;align-items:center;justify-content:space-between;gap:12px;border-bottom:1px solid #e9edf4;padding-inline:17px;color:#8a94a7;font-size:8px;font-weight:900;letter-spacing:.1em}
.br-art-window-brand{display:flex;gap:4px}
.br-art-window-brand i{width:7px;height:7px;border-radius:50%;background:#d4d9e4}
.br-art-window-brand i:first-child{background:#ff8b79}.br-art-window-brand i:nth-child(2){background:#f4c86b}
.br-art-window-status{color:#159c7b;font-size:9px;letter-spacing:0}
.br-art-journey-body{padding:30px clamp(20px,3vw,34px) 22px}
.br-art-kicker{margin-bottom:22px;color:#969fb0;font-size:9px;font-weight:900;letter-spacing:.12em}
.br-art-journey-line{display:flex;align-items:center;gap:13px;padding-block:13px;border-bottom:1px solid #edf0f5}
.br-art-journey-icon{display:grid;width:35px;height:35px;flex:0 0 auto;place-items:center;border:1px solid #e6e7ff;border-radius:11px;background:#f0efff;color:#6464d9;font-size:9px;font-weight:900}
.br-art-journey-copy{display:grid;gap:4px}
.br-art-journey-copy strong{color:#25314a;font-size:12px;font-weight:900}
.br-art-journey-copy small{color:#929bad;font-size:9px}
.br-art-journey-line>b{margin-inline-start:auto;color:#17a27d;font-size:15px}
.br-art-journey-footer{display:flex;justify-content:space-between;gap:12px;padding-top:21px;color:#7b8699;font-size:9px;font-weight:750}
.br-art-journey-footer span:last-child{color:#6464d9;font-size:15px}
.br-art-floating-note{position:absolute;z-index:3;inset-inline-start:-22px;bottom:25px;display:flex;align-items:center;gap:12px;border:1px solid #ffffffbf;border-radius:15px;padding:13px 17px;background:#fffffff7;box-shadow:0 18px 46px #0000003d;color:#18233b}
.br-art-floating-note>span{display:grid;width:36px;height:36px;place-items:center;border-radius:11px;background:#f0efff;color:#6364df;font-size:16px}
.br-art-floating-note div{display:grid;gap:3px}
.br-art-floating-note strong{font-size:10px;font-weight:900}.br-art-floating-note small{color:#8993a5;font-size:9px}

/* Feature dashboard illustration */
.br-art-dashboard{display:grid;grid-template-columns:58px minmax(0,1fr);min-height:350px;overflow:hidden;transform:perspective(1100px) rotateY(-5deg) rotateX(2deg)}
[dir=rtl] .br-art-dashboard{transform:perspective(1100px) rotateY(5deg) rotateX(2deg)}
.br-art-dashboard-side{display:flex;flex-direction:column;align-items:center;gap:17px;border-inline-end:1px solid #edf0f5;padding:17px 8px;background:#f6f7fb}
.br-art-dashboard-logo{display:grid;width:28px;height:28px;margin-bottom:9px;place-items:center;border-radius:9px;background:#202d4b;color:#fff;font-size:10px;font-weight:900}
.br-art-dashboard-side i{display:grid;width:30px;height:30px;place-items:center;border-radius:9px;color:#9aa3b2;font-size:14px;font-style:normal}
.br-art-dashboard-side i.is-active{background:#ececff;color:#6264dc}
.br-art-dashboard-main{min-width:0;padding:22px clamp(14px,2.2vw,24px);background:#fff}
.br-art-dashboard-top{display:flex;justify-content:space-between;gap:10px;color:#33405a;font-size:10px;font-weight:900}
.br-art-dashboard-top small{color:#159c7b;font-size:8px}
.br-art-dashboard-welcome{margin-top:23px;color:#1e2a43;font-size:clamp(17px,2vw,22px);font-weight:900;letter-spacing:-.04em}
.br-art-dashboard-sub{margin-top:5px;color:#9099aa;font-size:9px}
.br-art-mini-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-top:19px}
.br-art-mini-stats div{display:grid;gap:12px;border:1px solid #edf0f5;border-radius:10px;padding:10px;background:#fff}
.br-art-mini-stats small{color:#8691a4;font-size:8px}.br-art-mini-stats b{color:#6667df;font-size:17px}
.br-art-schedule{margin-top:16px;overflow:hidden;border:1px solid #edf0f5;border-radius:11px}
.br-art-schedule-head{display:flex;justify-content:space-between;gap:8px;border-bottom:1px solid #edf0f5;padding:10px 12px;color:#293650;font-size:9px}
.br-art-schedule-head span{color:#8b95a7;font-size:8px}
.br-art-schedule-row{display:flex;align-items:center;gap:8px;min-width:0;border-bottom:1px solid #f0f2f6;padding:9px 11px}
.br-art-schedule-row:last-child{border-bottom:0}
.br-art-schedule-row time{color:#6565df;font-size:8px;font-weight:900}
.br-art-schedule-row i{width:6px;height:6px;flex:0 0 auto;border-radius:50%;background:#16a37a}
.br-art-schedule-row span{overflow:hidden;color:#445069;font-size:8px;font-weight:800;text-overflow:ellipsis;white-space:nowrap}
.br-art-schedule-row b{margin-inline-start:auto;color:#159c7b;font-size:7px;white-space:nowrap}

/* Solutions calendar illustration */
.br-art-calendar{padding:25px 24px 20px;transform:perspective(1100px) rotateY(-4deg) rotateX(2deg) rotate(1deg)}
[dir=rtl] .br-art-calendar{transform:perspective(1100px) rotateY(4deg) rotateX(2deg) rotate(-1deg)}
.br-art-calendar-head{display:flex;justify-content:space-between;gap:12px}
.br-art-calendar-head div{display:grid;gap:7px}
.br-art-calendar-head small{color:#999fb0;font-size:8px;font-weight:900;letter-spacing:.12em}
.br-art-calendar-head strong{color:#25314b;font-size:17px;font-weight:900}
.br-art-calendar-head>span{display:grid;width:31px;height:31px;place-items:center;border-radius:9px;background:#f0efff;color:#6464d9}
.br-art-week,.br-art-calendar-grid{display:grid;grid-template-columns:46px repeat(5,minmax(0,1fr));gap:5px}
.br-art-week{margin-top:27px;border-bottom:1px solid #edf0f5;padding-bottom:10px;color:#8792a4;text-align:center;font-size:8px;font-weight:900}
.br-art-calendar-grid{min-height:185px;padding-top:10px}
.br-art-time-labels{display:flex;flex-direction:column;justify-content:space-between;color:#a0a8b6;font-size:8px}
.br-art-day{display:flex;flex-direction:column;justify-content:space-around;gap:7px;border-inline-start:1px solid #eff1f6;padding-inline:4px}
.br-art-day>i{display:block;height:30px;border-radius:5px;background:#f1f3f7}
.br-art-day>i.is-purple{border-inline-start:3px solid #7775eb;background:#e8e7ff}
.br-art-day>i.is-coral{border-inline-start:3px solid #ff967f;background:#ffebe5}
.br-art-day>i.is-teal{border-inline-start:3px solid #45b99a;background:#e0f5ef}
.br-art-day.is-soft>i{background:#f8f8fb}
.br-art-calendar-foot{display:flex;flex-wrap:wrap;gap:14px;border-top:1px solid #edf0f5;padding-top:14px;color:#778297;font-size:8px;font-weight:800}
.br-art-calendar-foot span{display:flex;align-items:center;gap:6px}
.br-art-calendar-foot i{width:7px;height:7px;border-radius:2px;background:#7775eb}
.br-art-calendar-foot i.is-coral{background:#ff967f}.br-art-calendar-foot i.is-teal{background:#45b99a}

/* Pricing and contact illustrations */
.br-art-plan-stack{display:grid;min-height:350px;align-content:center;justify-items:center;overflow:hidden;padding:28px;background:radial-gradient(circle at 50% 35%,#eef0ff,#fbfcff 66%)}
.br-art-plan-label{margin-bottom:17px;color:#8993a7;font-size:8px;font-weight:900;letter-spacing:.16em}
.br-art-plan-card{width:min(100%,310px);border:1px solid #e5e8f2;border-radius:15px;padding:14px 17px;background:#fff;box-shadow:0 10px 25px #1b27400f}
.br-art-plan-card.is-back{width:min(78%,260px);transform:translateY(18px) rotate(7deg);opacity:.62}
.br-art-plan-card.is-middle{width:min(88%,285px);transform:translateY(9px) rotate(-4deg);opacity:.82}
.br-art-plan-card.is-front{position:relative;z-index:2;padding:21px;box-shadow:0 22px 42px #26305529}
.br-art-plan-card.is-front>div{display:flex;justify-content:space-between;gap:12px}
.br-art-plan-card.is-front>div span{color:#8993a5;font-size:7px;font-weight:900;letter-spacing:.13em}
.br-art-plan-card.is-front>div b{color:#293653;font-size:10px}
.br-art-plan-card.is-front>strong{display:block;margin-top:18px;color:#202d48;font-size:17px;font-weight:900}
.br-art-plan-card>i{display:block;width:88%;height:6px;margin-top:11px;border-radius:10px;background:#edf0f6}
.br-art-plan-card>i:nth-of-type(2){width:68%}
.br-art-plan-card.is-front>i:first-of-type{width:88%;margin-top:18px;background:#e8e8ff}
.br-art-plan-card.is-front>i:nth-of-type(2){width:73%}.br-art-plan-card.is-front>i:nth-of-type(3){width:53%}
.br-art-plan-foot{display:flex;flex-wrap:wrap;justify-content:center;gap:12px 19px;margin-top:20px;color:#748096;font-size:8px;font-weight:800}
.br-art-plan-foot span{white-space:nowrap}
.br-art-conversation{width:min(100%,405px);padding:20px;transform:perspective(1100px) rotateY(-4deg) rotateX(2deg)}
[dir=rtl] .br-art-conversation{transform:perspective(1100px) rotateY(4deg) rotateX(2deg)}
.br-art-conversation-head{display:flex;align-items:center;gap:10px;border-bottom:1px solid #edf0f5;padding-bottom:15px}
.br-art-avatar{display:grid;width:34px;height:34px;place-items:center;border-radius:11px;background:#202d4b;color:#fff;font-size:12px;font-weight:900}
.br-art-conversation-head div{display:grid;gap:3px}
.br-art-conversation-head strong{color:#27334b;font-size:10px}.br-art-conversation-head small{color:#929bad;font-size:8px}
.br-art-conversation-head>i{width:7px;height:7px;margin-inline-start:auto;border-radius:50%;background:#22b78a}
.br-art-message{max-width:88%;margin-top:16px;border-radius:13px;padding:12px 14px;font-size:10px;line-height:1.8}
.br-art-message.is-received{margin-inline-end:auto;border-end-start-radius:4px;background:#f1f3f8;color:#48546a}
.br-art-message.is-sent{margin-inline-start:auto;border-end-end-radius:4px;background:#ececff;color:#4d50b9}
.br-art-conversation-foot{display:flex;justify-content:space-between;gap:12px;margin-top:21px;border:1px solid #e9edf4;border-radius:10px;padding:11px 13px;color:#a0a8b6;font-size:9px}
.br-art-conversation-foot b{color:#6565df;font-size:14px}

/* Dark hero footer strip */
.br-marketing-page .br-hero-bottom{border-top:1px solid #ffffff1c;background:#060e1b47}
.br-marketing-page .br-hero-bottom-inner{display:flex;min-height:78px;align-items:center;justify-content:space-between;gap:22px}
.br-marketing-page .br-hero-bottom-inner>span{color:#8190aa;font-size:9px;font-weight:900;letter-spacing:.14em}
.br-marketing-page .br-hero-bottom-inner>div{display:flex;flex-wrap:wrap;gap:14px 30px;color:#d8dfeb;font-size:10px;font-weight:800}
.br-marketing-page .br-hero-bottom-inner>div span{display:inline-flex;align-items:center;gap:9px}
.br-marketing-page .br-hero-bottom-inner>div span:before{width:5px;height:5px;border-radius:50%;background:var(--coral);content:""}

/* About */
.br-about-intro{padding-top:clamp(74px,8vw,108px)}
.br-about-intro-grid{display:grid;grid-template-columns:minmax(0,.9fr) minmax(0,1.1fr);gap:clamp(35px,7vw,100px);align-items:start}
.br-marketing-page .br-section-kicker{margin:0 0 14px;color:var(--indigo);font-size:10px;font-weight:900;letter-spacing:.13em;line-height:1.7;text-transform:uppercase}
[dir=rtl] .br-marketing-page .br-section-kicker{letter-spacing:0}
.br-marketing-page .br-section-title{margin:0;color:var(--ink);font-size:clamp(30px,3.7vw,48px);font-weight:850;letter-spacing:-.05em;line-height:1.18;text-wrap:balance}
[dir=rtl] .br-marketing-page .br-section-title{letter-spacing:0;line-height:1.42}
.br-about-intro-copy>p{margin:0;color:var(--muted);font-size:clamp(16px,1.5vw,18px);line-height:1.9}
.br-about-signature{display:flex;align-items:center;gap:12px;margin-top:31px;border-top:1px solid var(--line);padding-top:18px}
.br-about-signature>span{color:var(--indigo);font-size:23px;font-weight:950;letter-spacing:-.08em}
.br-about-signature>small{color:var(--muted);font-size:8px;font-weight:900;letter-spacing:.13em}
.br-about-pillars{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px;margin-top:58px}
.br-about-pillar{position:relative;min-height:255px;overflow:hidden;border:1px solid var(--line);border-radius:18px;padding:27px;background:var(--s);transition:transform .22s,box-shadow .22s,border-color .22s}
.br-about-pillar:hover{transform:translateY(-5px);border-color:#6366f15c;box-shadow:0 22px 55px #121e3417}
.br-pillar-index{color:#b94b3e;font-size:10px;font-weight:950;letter-spacing:.1em}
.br-pillar-mark{display:grid;width:41px;height:41px;margin-top:20px;place-items:center;border:1px solid #6366f12e;border-radius:12px;background:#6366f114;color:var(--indigo);font-size:17px}
.br-about-pillar h3{margin:20px 0 0;color:var(--ink);font-size:18px;font-weight:900;line-height:1.5}
.br-about-pillar p{margin:10px 0 0;color:var(--muted);font-size:14px;line-height:1.85}
.br-about-principles{background:var(--s)}
.br-about-principles-grid{display:grid;grid-template-columns:minmax(0,.8fr) minmax(0,1.2fr);align-items:start;gap:clamp(40px,7vw,100px)}
.br-about-principles-heading{position:sticky;top:120px}
.br-about-principles-heading .br-section-desc{max-width:390px;margin-top:17px;color:var(--muted);font-size:14px;line-height:1.9}
.br-marketing-page .br-principles{border-top:1px solid var(--line)}
.br-marketing-page .br-principle{grid-template-columns:35px minmax(0,1fr) 20px;align-items:start;gap:13px;padding-block:22px;border-bottom:1px solid var(--line)}
.br-marketing-page .br-principle>b{color:#b94b3e;font-size:10px}
.br-marketing-page .br-principle h3{color:var(--ink);font-size:15px;font-weight:900}
.br-marketing-page .br-principle p{margin-top:6px;color:var(--muted);font-size:12px;line-height:1.85}
.br-marketing-page .br-principle>span{color:#a3a9b7;font-size:14px}
.br-about-audience{background:#eeedf8}
.dark .br-marketing-page .br-about-audience{background:#111a30}
.br-about-audience-inner{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:center;gap:35px}
.br-about-audience-inner .br-section-title{max-width:560px}
.br-about-audience-inner>div:first-child>p:last-child{max-width:530px;margin:15px 0 0;color:var(--muted);font-size:15px;line-height:1.8}
.br-marketing-page .br-tags{display:flex;flex-wrap:wrap;gap:9px;margin:0}
.br-marketing-page .br-tags span{border:1px solid #6366f129;border-radius:9px;padding:10px 13px;background:#ffffffb8;color:#4d5870;font-size:11px;font-weight:800}
.dark .br-marketing-page .br-tags span{border-color:var(--line);background:#18243a;color:#d4dced}

/* Features */
.br-features-section{background:var(--s)}
.br-section-head-row{display:grid;grid-template-columns:minmax(0,1fr) minmax(260px,.7fr);align-items:end;gap:34px;max-width:none;margin-bottom:42px}
.br-section-head-row .br-section-title{max-width:650px}
.br-section-head-row .br-section-desc{margin:0;color:var(--muted);font-size:15px;line-height:1.8}
.br-feature-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}
.br-feature-card{position:relative;display:flex;min-height:245px;flex-direction:column;justify-content:space-between;overflow:hidden;border:1px solid var(--line);border-radius:17px;padding:24px;background:var(--p);transition:transform .22s,border-color .22s,box-shadow .22s}
.br-feature-card:hover{transform:translateY(-4px);border-color:#6366f161;box-shadow:0 20px 48px #121e3414}
.br-feature-card-top{display:flex;align-items:center;justify-content:space-between;gap:12px}
.br-feature-icon{display:grid;width:47px;height:47px;place-items:center;border:1px solid #6366f12e;border-radius:13px;background:#6366f114;color:var(--indigo)}
.br-feature-icon svg{width:22px;height:22px;fill:none;stroke:currentColor;stroke-linecap:round;stroke-linejoin:round;stroke-width:1.6}
.br-feature-number{color:#9ba3b2;font-size:10px;font-weight:900;letter-spacing:.12em}
.br-feature-card h3{margin:27px 0 0;color:var(--ink);font-size:17px;font-weight:900}
.br-feature-card p{margin:9px 0 0;color:var(--muted);font-size:14px;line-height:1.8}
.br-feature-arrow{position:absolute;inset-inline-end:23px;bottom:23px;color:#a2aabd;font-size:16px;transition:color .2s,transform .2s}
.br-feature-card:hover .br-feature-arrow{color:var(--indigo);transform:translate(2px,-2px)}
.br-feature-process,.br-solutions-capabilities{background:#f0eff8}
.dark .br-marketing-page .br-feature-process,.dark .br-marketing-page .br-solutions-capabilities{background:#101a2d}
.br-marketing-page .br-section-head.center{max-width:700px;margin:0 auto 40px;text-align:center}
.br-process-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:0;overflow:hidden;border:1px solid var(--line);border-radius:17px;background:var(--s)}
.br-process-step{display:flex;gap:17px;padding:27px}
.br-process-step+.br-process-step{border-inline-start:1px solid var(--line)}
.br-process-step>span{display:grid;width:37px;height:37px;flex:0 0 auto;place-items:center;border-radius:11px;background:#ececff;color:#6264d8;font-size:10px;font-weight:950}
.br-process-step h3{margin:1px 0 0;color:var(--ink);font-size:14px;font-weight:900}
.br-process-step p{margin:8px 0 0;color:var(--muted);font-size:14px;line-height:1.75}

/* Solutions */
.br-solutions-section{background:var(--s)}
.br-industry-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.br-industry-card{position:relative;display:flex;min-height:255px;flex-direction:column;justify-content:space-between;overflow:hidden;border:1px solid var(--line);border-radius:18px;padding:26px 29px;background:var(--p);isolation:isolate}
.br-industry-card:before{position:absolute;z-index:-1;top:-75px;inset-inline-end:-65px;width:220px;aspect-ratio:1;border:1px solid #6366f129;border-radius:50%;box-shadow:0 0 0 25px #6366f109,0 0 0 50px #6366f106;content:""}
.br-industry-top{display:flex;justify-content:space-between;align-items:center}
.br-industry-top>span{color:#a0a7b5;font-size:10px;font-weight:900;letter-spacing:.12em}
.br-industry-top>b{display:grid;width:42px;height:42px;place-items:center;border:1px solid #6366f12e;border-radius:13px;background:#6366f114;color:var(--indigo);font-size:18px}
.br-industry-card h3{margin:0;color:var(--ink);font-size:22px;font-weight:900}
.br-industry-card strong{display:block;margin-top:8px;color:#535ec1;font-size:12px;font-weight:850}
.dark .br-industry-card strong{color:#a4a6ff}
.br-industry-card p{max-width:470px;margin:9px 0 0;color:var(--muted);font-size:14px;line-height:1.8}
.br-industry-2:before{border-color:#ff7a6633;box-shadow:0 0 0 25px #ff7a660a,0 0 0 50px #ff7a6606}
.br-industry-2 .br-industry-top>b{border-color:#ff7a6638;background:#ff7a6617;color:#e98270}
.br-industry-3:before{border-color:#16a37a33;box-shadow:0 0 0 25px #16a37a0a,0 0 0 50px #16a37a06}
.br-industry-3 .br-industry-top>b{border-color:#16a37a38;background:#16a37a17;color:#159c7b}
.br-industry-4:before{border-color:#4389ca33;box-shadow:0 0 0 25px #4389ca0a,0 0 0 50px #4389ca06}
.br-industry-4 .br-industry-top>b{border-color:#4389ca38;background:#4389ca17;color:#4389ca}
.br-solutions-capabilities-grid{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);align-items:center;gap:clamp(40px,7vw,100px)}
.br-solutions-capabilities-grid .br-section-title,.br-solutions-capabilities-grid .br-section-desc{max-width:550px}
.br-solutions-capabilities-grid .br-section-desc{margin:16px 0 0;color:var(--muted);font-size:15px;line-height:1.8}
.br-marketing-page .br-capabilities{display:grid;gap:0;margin:0;padding:0;list-style:none}
.br-marketing-page .br-capabilities li{display:flex;align-items:center;gap:13px;border-bottom:1px solid var(--line);padding-block:17px;color:var(--ink);font-size:13px;font-weight:800}
.br-marketing-page .br-capabilities li:first-child{border-top:1px solid var(--line)}
.br-marketing-page .br-capabilities li>span{display:grid;width:25px;height:25px;flex:0 0 auto;place-items:center;border-radius:8px;background:#16a37a1f;color:#159c7b;font-size:11px;font-weight:900}

/* Pricing */
.br-pricing-section{background:var(--p)}
.br-pricing-intro{max-width:770px;margin:0 auto 46px;text-align:center}
.br-pricing-intro .br-section-desc{margin-top:17px;color:var(--muted);font-size:14px;line-height:1.9}
.br-marketing-page .br-pricing-card{position:relative;display:flex;min-height:100%;flex-direction:column;overflow:hidden;border:1px solid var(--line);border-radius:18px;padding:29px;background:var(--s);box-shadow:0 12px 35px #121e340b;transition:transform .22s,box-shadow .22s,border-color .22s}
.br-marketing-page .br-pricing-card:before{position:absolute;inset-inline:0;top:0;height:4px;background:linear-gradient(90deg,#6366f1,#9b8bf8,#ff9a83);content:""}
.br-marketing-page .br-pricing-card:hover{transform:translateY(-5px);border-color:#6366f155;box-shadow:0 24px 55px #121e341a}
.br-pricing-card-top{min-height:155px}
.br-plan-symbol{display:inline-grid;width:39px;height:39px;place-items:center;border-radius:11px;background:#202d4b;color:#fff;font-size:12px;font-weight:950}
.br-pricing-card-top>small{display:block;margin-top:19px;color:var(--indigo);font-size:9px;font-weight:900;letter-spacing:.12em;text-transform:uppercase}
.br-marketing-page .br-pricing-card h3{margin:9px 0 0;color:var(--ink);font-size:22px;font-weight:900}
.br-pricing-card-top p{margin:8px 0 0;color:var(--muted);font-size:14px;line-height:1.75}
.br-marketing-page .br-price{display:flex;align-items:baseline;gap:9px;margin-top:17px;color:var(--ink)}
.br-marketing-page .br-price strong{font-size:clamp(34px,4vw,47px);font-weight:950;letter-spacing:-.055em;line-height:1.1}
.br-marketing-page .br-price span{color:var(--muted);font-size:12px;font-weight:850}
.br-marketing-page .br-price-period{margin:7px 0 0;color:var(--muted);font-size:11px}
.br-plan-includes{margin-top:25px;border-top:1px solid var(--line);padding-top:18px}
.br-plan-includes>span{color:var(--ink);font-size:11px;font-weight:900}
.br-marketing-page .br-pricing-features{display:grid;gap:11px;margin:15px 0 26px;padding:0;border:0;list-style:none}
.br-marketing-page .br-pricing-features li{display:flex;align-items:flex-start;gap:9px;color:var(--muted);font-size:14px;line-height:1.65}
.br-marketing-page .br-pricing-features li:before{content:"✓";color:#159c7b;font-size:12px;font-weight:950}
.br-marketing-page .br-pricing-card>.br-button-primary{width:100%;min-height:48px;margin-top:auto;border-radius:11px}
.br-marketing-page .br-pricing-empty{max-width:670px;margin-inline:auto;border:1px solid var(--line);border-radius:20px;padding:55px 30px;background:var(--s);text-align:center;box-shadow:0 15px 45px #121e340d}
.br-pricing-empty-icon{display:grid;width:54px;height:54px;margin:0 auto 18px;place-items:center;border-radius:16px;background:#efefff;color:var(--indigo);font-size:24px}
.br-marketing-page .br-pricing-empty p{max-width:470px;margin:0 auto 23px;color:var(--muted);font-size:14px;line-height:1.9}

/* Contact */
.br-contact-section{background:var(--p)}
.br-contact-layout{display:grid;grid-template-columns:minmax(0,1.24fr) minmax(275px,.76fr);align-items:start;gap:22px}
.br-marketing-page .br-contact-panel{border:1px solid var(--line);border-radius:20px;padding:clamp(25px,4vw,43px);background:var(--s);box-shadow:0 18px 55px #121e340e}
.br-contact-panel-heading{max-width:640px;margin-bottom:26px}
.br-contact-panel-heading h2{margin:0;color:var(--ink);font-size:clamp(25px,3vw,32px);font-weight:900;letter-spacing:-.035em}
[dir=rtl] .br-contact-panel-heading h2{letter-spacing:0}
.br-contact-panel-heading>p:last-child{margin:9px 0 0;color:var(--muted);font-size:14px;line-height:1.8}
.br-marketing-page .br-contact-form{display:grid;gap:20px}
.br-marketing-page .br-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:17px}
.br-marketing-page .br-field{display:grid;min-width:0;gap:8px}
.br-marketing-page .br-field.full{grid-column:1/-1}
.br-marketing-page .br-field label{color:var(--ink);font-size:12px;font-weight:850}
.br-marketing-page .br-field input,.br-marketing-page .br-field textarea{width:100%;min-height:49px;border:1px solid var(--line);border-radius:10px;padding:12px 14px;background:var(--p)!important;color:var(--ink)!important;caret-color:var(--ink)!important;font:inherit;font-size:14px;transition:border-color .18s,box-shadow .18s}
.br-marketing-page .br-field input::placeholder,.br-marketing-page .br-field textarea::placeholder{color:#929caf!important;opacity:1}
.br-marketing-page .br-field textarea{min-height:145px;resize:vertical;line-height:1.8}
.br-marketing-page .br-field input:focus,.br-marketing-page .br-field textarea:focus{outline:none;border-color:var(--indigo);box-shadow:0 0 0 4px #6366f11c}
.br-marketing-page .br-field-error{color:#d94841;font-size:10px;font-weight:750}
.br-contact-submit{display:flex;align-items:center;justify-content:space-between;gap:18px;border-top:1px solid var(--line);padding-top:19px}
.br-contact-submit>p{max-width:390px;margin:0;color:var(--muted);font-size:10px;line-height:1.8}
.br-contact-submit .br-button-primary{flex:0 0 auto}
.br-marketing-page .br-honeypot{position:absolute!important;inset-inline-start:-10000px!important;width:1px!important;height:1px!important;overflow:hidden!important}
.br-contact-aside{display:grid;gap:14px}
.br-contact-aside-card{border:1px solid var(--line);border-radius:17px;padding:25px;background:var(--s);box-shadow:0 12px 35px #121e340a}
.br-contact-aside-primary{background:#101b31;color:#fff}
.br-contact-aside-icon{display:grid;width:39px;height:39px;margin-bottom:23px;place-items:center;border:1px solid #ffffff30;border-radius:11px;background:#ffffff14;color:#c6c7ff;font-size:15px}
.br-contact-aside-card:not(.br-contact-aside-primary) .br-contact-aside-icon{border-color:#6366f12e;background:#6366f114;color:var(--indigo)}
.br-contact-aside-primary .br-section-kicker{color:#c4c9ff}
.br-contact-aside-card h3{margin:0;color:var(--ink);font-size:16px;font-weight:900;line-height:1.55}
.br-contact-aside-primary h3{color:#fff}
.br-contact-aside-card>p:not(.br-section-kicker){margin:9px 0 0;color:var(--muted);font-size:13px;line-height:1.8}
.br-contact-aside-primary>p:not(.br-section-kicker){color:#bdc8d9}
.br-contact-aside-card a{display:inline-flex;align-items:center;gap:8px;max-width:100%;margin-top:16px;color:var(--indigo);font-size:12px;font-weight:850;text-decoration:none;overflow-wrap:anywhere}
.br-contact-aside-primary a{color:#fff}
.br-contact-aside-card a span{font-size:14px}
.br-contact-unset{margin:10px 0 0;color:#bdc8d9;font-size:13px;line-height:1.8}
.br-contact-aside-note{display:flex;align-items:center;gap:13px;padding:11px 8px}
.br-contact-aside-note>span{color:var(--indigo);font-size:22px;font-weight:950;letter-spacing:-.1em}
.br-contact-aside-note>p{margin:0;color:var(--muted);font-size:10px;line-height:1.75}
.br-marketing-page .br-flash{margin-bottom:17px;border:1px solid #16a37a47;border-radius:10px;padding:13px 15px;background:#16a37a14;color:#12805f;font-size:12px}
.br-marketing-page .br-error{margin-bottom:17px;border:1px solid #d9484133;border-radius:10px;padding:12px 14px;background:#d948410f;color:#c43d38;font-size:12px}

/* Closing CTA */
.br-marketing-cta-section{padding-top:0}
.br-marketing-page .br-cta{position:relative;display:flex;align-items:center;justify-content:space-between;gap:30px;overflow:hidden;border-radius:20px;padding:clamp(32px,4.5vw,55px);background:radial-gradient(circle at 90% 5%,#6366f153,transparent 33%),radial-gradient(circle at 0 100%,#ff7a661f,transparent 29%),#101b31;color:#fff}
.br-marketing-page .br-cta>div{position:relative;z-index:1;max-width:770px}
.br-marketing-page .br-cta>div>p{margin:0 0 15px;color:#b8c0ff;font-size:9px;font-weight:900;letter-spacing:.15em}
.br-marketing-page .br-cta h2{margin:0;color:#fff;font-size:clamp(25px,3vw,39px);font-weight:900;line-height:1.3}
.br-marketing-page .br-cta span{display:block;margin-top:9px;color:#c4cddd;font-size:12px;line-height:1.85}
.br-marketing-page .br-cta .br-button-light{min-height:49px;border:1px solid #ffffff40;border-radius:11px;padding-inline:21px;background:#ffffff17;color:#fff!important;font-size:12px;font-weight:850;text-decoration:none;white-space:nowrap;transition:background .2s,transform .2s}
.br-marketing-page .br-cta .br-button-light:hover{transform:translateY(-2px);background:#ffffff29}
.br-marketing-page a:focus-visible,.br-marketing-page button:focus-visible{outline:3px solid #6366f18c;outline-offset:3px}

/* Responsive */
@media(max-width:1100px){
 .br-marketing-page .br-header-inner{gap:14px}.br-marketing-page .br-site-brand{width:137px}.br-marketing-page .br-primary-nav{gap:11px}.br-marketing-page .br-primary-nav a{font-size:11px}
 .br-marketing-hero-grid{grid-template-columns:minmax(0,.95fr) minmax(0,1.05fr);gap:30px}.br-art-floating-note{inset-inline-start:-7px}
}
@media(max-width:900px){
 .br-marketing-hero-grid{grid-template-columns:1fr;gap:15px;min-height:0;padding-block:70px 45px}.br-marketing-copy{max-width:760px}.br-hero-art{min-height:390px;margin-top:12px}
 .br-about-intro-grid,.br-about-principles-grid,.br-about-audience-inner,.br-solutions-capabilities-grid{grid-template-columns:1fr;gap:28px}.br-about-principles-heading{position:static}
 .br-about-pillars{margin-top:40px}.br-feature-grid{grid-template-columns:repeat(2,minmax(0,1fr))}.br-section-head-row{grid-template-columns:1fr;gap:12px}
 .br-contact-layout{grid-template-columns:minmax(0,1fr) minmax(245px,.75fr)}
}
@media(max-width:640px){
 .br-marketing-page .br-container{width:calc(100% - 32px)}
 .br-marketing-page .br-header-inner{width:calc(100% - 28px);min-height:70px}.br-marketing-page .br-site-brand{width:130px;height:47px}
 .br-marketing-page .br-footer-main.br-footer-columns{grid-template-columns:repeat(2,minmax(0,1fr));gap:27px 15px;padding-block:39px 32px}
 .br-marketing-page .br-footer-brand-block{grid-column:1/-1}.br-marketing-page .br-footer-bottom{width:calc(100% - 32px);flex-direction:column;gap:7px}
 .br-marketing-hero-grid{padding-block:59px 28px}.br-marketing-page .br-page-eyebrow{margin-bottom:17px;font-size:9px}
 .br-marketing-page .br-page-title{font-size:clamp(37px,10vw,49px);line-height:1.12}
 [dir=rtl] .br-marketing-page .br-page-title{line-height:1.4}
 .br-marketing-page .br-page-lead{margin-top:18px;font-size:14px;line-height:1.9}.br-marketing-actions{margin-top:24px}
 .br-marketing-page .br-marketing-actions .br-button-primary{width:100%;min-height:49px}
 .br-hero-art{min-height:325px;margin-top:20px}.br-hero-art:before{width:72%}
 .br-art-window,.br-art-dashboard,.br-art-calendar,.br-art-plan-stack,.br-art-conversation{border-radius:17px}
 .br-art-window,.br-art-dashboard,.br-art-calendar,.br-art-conversation{transform:none}
 .br-art-dashboard{min-height:325px;grid-template-columns:42px minmax(0,1fr)}
 .br-art-dashboard-side{gap:13px;padding:13px 5px}.br-art-dashboard-side i{width:27px;height:27px}
 .br-art-dashboard-main{padding:17px 12px}.br-art-dashboard-welcome{margin-top:18px;font-size:17px}
 .br-art-mini-stats{gap:5px}.br-art-mini-stats div{gap:8px;padding:8px 6px}
 .br-art-schedule-row{gap:6px;padding-inline:8px}.br-art-schedule-row span{font-size:7px}.br-art-schedule-row b{font-size:6px}
 .br-art-calendar{padding:20px 15px 16px}.br-art-calendar-head strong{font-size:15px}
 .br-art-week,.br-art-calendar-grid{grid-template-columns:36px repeat(5,minmax(0,1fr))}
 .br-art-calendar-grid{min-height:155px}.br-art-day{padding-inline:2px}.br-art-day>i{height:25px}.br-art-calendar-foot{gap:9px;font-size:7px}
 .br-art-plan-stack{min-height:315px;padding:20px 13px}.br-art-conversation{padding:16px}
 .br-art-floating-note{inset-inline-start:0;bottom:0;padding:10px 12px}.br-art-floating-note>span{width:31px;height:31px}.br-art-floating-note strong{font-size:9px}
 .br-marketing-page .br-hero-bottom-inner{align-items:flex-start;flex-direction:column;justify-content:center;gap:12px;min-height:75px;padding-block:14px}
 .br-marketing-page .br-hero-bottom-inner>div{gap:8px 16px;font-size:9px}.br-marketing-page .br-hero-bottom-inner>span{font-size:8px}
 .br-page-section{padding-block:60px}.br-marketing-page .br-section-title{font-size:clamp(28px,8vw,37px);line-height:1.24}
 [dir=rtl] .br-marketing-page .br-section-title{line-height:1.48}
 .br-about-pillars,.br-feature-grid,.br-industry-grid,.br-process-grid{grid-template-columns:1fr}
 .br-about-pillars{margin-top:30px}.br-about-pillar{min-height:220px}
 .br-about-audience-inner{gap:22px}.br-section-head-row{margin-bottom:28px}
 .br-feature-card{min-height:215px}.br-process-step{padding:22px}.br-process-step+.br-process-step{border-inline-start:0;border-top:1px solid var(--line)}
 .br-industry-card{min-height:225px;padding:23px}
 .br-marketing-page .br-pricing-card{padding:24px}.br-pricing-card-top{min-height:0}
 .br-contact-layout{grid-template-columns:1fr}.br-marketing-page .br-contact-panel{padding:23px 19px}
 .br-marketing-page .br-form-grid{grid-template-columns:1fr;gap:14px}.br-marketing-page .br-field.full{grid-column:auto}
 .br-contact-submit{align-items:stretch;flex-direction:column}.br-contact-submit .br-button-primary{width:100%}
 .br-contact-aside{grid-template-columns:1fr}
 .br-marketing-page .br-cta{align-items:flex-start;flex-direction:column;gap:22px;border-radius:16px;padding:29px 23px}
 .br-marketing-page .br-cta .br-button-light{width:100%}
}
@media(prefers-reduced-motion:reduce){
 .br-marketing-page *,.br-marketing-page *:before,.br-marketing-page *:after{scroll-behavior:auto!important;transition-duration:.01ms!important;animation-duration:.01ms!important;animation-iteration-count:1!important}
}

</style>
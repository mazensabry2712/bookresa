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
</style>
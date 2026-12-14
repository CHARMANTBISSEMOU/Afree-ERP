<!doctype html>
<html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('page_title','Afree-ERP')</title>
<style>
:root{color-scheme:light;--ink:#142739;--muted:#55677b;--accent:#174c78;--line:#d8e3ee;--paper:#fff;--bg:#f3f6fa;--nav:#142b41}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:1rem/1.5 system-ui,sans-serif}a{color:#174c78}h1{font-size:clamp(1.65rem,4vw,2.55rem);letter-spacing:-.035em}h1,h2{line-height:1.18;margin:0 0 .6rem}h2{font-size:1.18rem}p{margin:.4rem 0 1rem;color:var(--muted)}:focus-visible{outline:3px solid #4d9de3;outline-offset:3px}
.shell{display:grid;grid-template-columns:16.4rem minmax(0,1fr);min-height:100vh}.rail{background:var(--nav);color:#fff;padding:1.25rem 1rem;min-width:0}.brand{display:flex;gap:.65rem;align-items:center;font-weight:800;color:#fff;text-decoration:none;font-size:1.18rem}.brand-cube{display:grid;place-items:center;background:#2b587a;border-radius:.55rem;width:2rem;height:2rem;font-size:.8rem}.nav-label{font-size:.77rem;color:#b9c9d9;letter-spacing:.09em;text-transform:uppercase;margin:1.5rem .45rem .45rem;font-weight:700}
.rail a:not(.brand),.rail summary{color:#edf4fb;text-decoration:none;padding:.43rem .55rem;border-radius:.4rem;display:block;overflow-wrap:anywhere}.rail a[aria-current],.rail a:hover,.rail summary:hover,.rail summary:focus-visible{background:#2c4b66}.nav-unit{position:relative}.rail .nav-unit>a{padding-right:2.35rem}.nav-unit summary{cursor:pointer;list-style:none;position:absolute;right:0;top:0}.nav-unit summary::-webkit-details-marker{display:none}.nav-unit details[open] summary .chev{display:inline-block;transform:rotate(180deg)}.nav-unit .subnav{padding:0 .3rem .45rem .8rem;border-left:1px solid #55718b;margin-left:.55rem;font-size:.9rem}.rail .subnav a:last-child.remove-nav{color:#ffc7c1}.nav-unit details:not([open]) .subnav{display:none}
.workspace{min-width:0}.top{display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:.72rem clamp(.9rem,4vw,2.4rem);border-bottom:1px solid var(--line);background:white}.top p{margin:0;color:var(--ink);font-weight:650}.main{max-width:74rem;margin:0 auto;padding:clamp(1.05rem,4vw,2.65rem)}.login-wrap{margin:clamp(1.6rem,8vw,5rem) auto;max-width:31rem;padding:0 1rem}.public-head{background:var(--nav);padding:1rem 1.5rem}.paper,.tile,.alert{background:var(--paper);padding:clamp(1rem,3vw,1.65rem);border-radius:.9rem;border:1px solid var(--line)}.hero{margin-bottom:1.25rem}.eyebrow{color:#496782;letter-spacing:.09em;text-transform:uppercase;font-size:.75rem;font-weight:800;margin-bottom:.65rem}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,245px),1fr));gap:1rem}.tile{color:inherit;text-decoration:none;display:block}.tile:hover{border-color:#49789e;background:#f8fbff}.icon{display:grid;place-items:center;background:#e9f1f9;color:#174c78;border-radius:.7rem;width:3rem;height:3rem;margin-bottom:.9rem}.icon svg{width:1.55rem;height:1.55rem}.tile .more{font-weight:700;color:var(--accent)}.alert{margin:.9rem 0;background:#fffbef;border-color:#e1c47d}.alert p{color:#583f14}.alert.danger,.error{color:#8e2820;background:#fff5f3;border-color:#dfaaa5;padding:.8rem;border-radius:.5rem}.notice{padding:.7rem 1rem;border-left:4px solid #3e7a63;background:#edf8f2;color:#224c3d}.tools,.buttons{display:flex;align-items:center;flex-wrap:wrap;gap:.55rem}.tools{border-bottom:1px solid var(--line);margin:1rem 0;padding-bottom:.8rem}.tools a,.pill{padding:.45rem .68rem;background:#edf3f9;border-radius:.42rem;text-decoration:none}.tools a[aria-current]{background:#174c78;color:white}.pill{font-size:.86rem;font-weight:700;display:inline-block}.muted{color:var(--muted)}.breadcrumb{font-size:.9rem;margin-bottom:.9rem}
label{font-weight:650;display:block;margin-top:.8rem}button,input,select{font:inherit;border-radius:.42rem}input:not([type=checkbox]),select{width:100%;padding:.61rem .7rem;border:1px solid #90a4b9}button,.btn{display:inline-block;cursor:pointer;border:none;text-decoration:none;background:var(--accent);color:white;padding:.55rem .8rem;font-weight:700;border-radius:.45rem}button.secondary,.btn.secondary{background:#eef3f7;color:#183954}button.danger{background:#962b23}.login-wrap button{margin-top:.9rem}.panel{padding-top:1rem}.sample{margin:.7rem 0;background:#f7f9fc;border:1px solid var(--line);border-radius:.5rem;padding:.65rem .9rem}.sample p:last-child{margin-bottom:0}.checkline{margin:.7rem 0;font-weight:500}.checkline input{margin-right:.35rem}
@media(max-width:760px){.shell{grid-template-columns:1fr}.rail{padding:.9rem 1rem}.rail .nav-label{margin:.9rem .45rem .25rem}.rail nav{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,145px),1fr));gap:.2rem}.nav-unit .subnav{font-size:.85rem}.main{padding:1rem}.top{padding:.65rem 1rem}}

[hidden]{display:none!important}.business-nav{display:block!important;margin-top:1.4rem}.nav-group+.nav-group{margin-top:.85rem}.rail .nav-label{font-size:.66rem;margin:.4rem .52rem .3rem;letter-spacing:.10em}.rail .nav-link{display:flex!important;align-items:center;gap:.65rem;line-height:1.25;padding:.5rem .54rem!important;font-size:.91rem;min-height:2.45rem}.rail .nav-link .icon{width:1.36rem;height:1.36rem;min-width:1.36rem;margin:0;color:#bcd6eb;background:transparent}.rail .nav-link .icon svg{width:1.17rem;height:1.17rem}.afree-photo-icon{display:inline-block;flex:0 0 auto;object-fit:cover;border-radius:.26rem;vertical-align:middle;filter:saturate(.85);box-shadow:0 0 0 1px #5f789336}.afree-photo-shortcuts>a{display:inline-flex;align-items:center;gap:.35rem}.catalog-nav>a,.tools.afree-photo-shortcuts>a{display:inline-flex;align-items:center;gap:.48rem}.rail .nav-link .nav-dot{width:1.36rem;min-width:1.36rem;text-align:center;color:#bfd0dd}.rail .overview{border:1px solid #527089}.top .product-context{font-size:.84rem;color:var(--muted);display:inline-block;margin-left:.48rem;font-weight:500}
.pagehead{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:.6rem 1.3rem;margin-bottom:1.2rem}.pagehead h1{margin:.25rem 0 .35rem}.pagehead p{margin-bottom:.35rem}.section-title{margin:1.5rem 0 .75rem}.dash-card{padding:1.2rem;background:white;border:1px solid var(--line);border-radius:.85rem}.metric-label{font-size:.88rem;font-weight:650;color:var(--muted)}.metric-number{display:block;font-size:clamp(1.4rem,3vw,2rem);line-height:1.15;margin:.45rem 0 .5rem;letter-spacing:-.03em}.metric-note{font-size:.77rem;color:var(--muted)}.dash-quick{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,220px),1fr));gap:.65rem}.quick-link{display:flex;gap:.8rem;align-items:center;min-width:0;background:#fff;border:1px solid var(--line);border-radius:.65rem;padding:.72rem;text-decoration:none;color:var(--ink)}.quick-link .icon{margin:0;width:2.3rem;height:2.3rem;min-width:2.3rem;border-radius:.5rem}.quick-link .icon svg{width:1.2rem;height:1.2rem}.quick-link:hover{border-color:#52789c;background:#f8fbff}.quick-link small{display:block;color:var(--muted);font-size:.8rem}.quiet-link{font-size:.88rem}.document-list{overflow-x:auto;border:1px solid var(--line);border-radius:.7rem}.document-list table{border-collapse:collapse;width:100%;font-size:.94rem}th,td{padding:.65rem .7rem;text-align:left;white-space:nowrap;border-bottom:1px solid var(--line)}th{background:#f1f6fa;font-size:.8rem;color:#405a72}tbody tr:last-child td{border-bottom:0}.settings-strip{margin-top:1.35rem;display:flex;gap:.65rem;flex-wrap:wrap}.settings-strip .btn{font-size:.9rem}.install-progress{margin-top:1rem;border:1px solid var(--line);border-radius:.65rem;background:#f5f9fc;padding:1rem}.install-track{height:.36rem;overflow:hidden;position:relative;border-radius:1rem;background:#d8e5ef}.install-track:before{content:"";position:absolute;inset:0 auto 0 0;width:35%;background:#2e6697;animation:working 1.15s ease-in-out infinite alternate}.install-progress[data-state="ready"] .install-track:before{width:100%;animation:none;background:#2b7758}.install-progress[data-state="error"] .install-track:before{width:100%;animation:none;background:#a13c32}.install-progress h2{margin-top:.7rem}.install-progress p{margin-bottom:.6rem}.install-progress ol{margin:.5rem 0 .8rem;padding-left:1.3rem;color:var(--muted)}.install-progress li[aria-current=step]{color:var(--accent);font-weight:800}.install-progress li[data-done=true]{color:#28634e}.install-progress li[data-done=true]::after{content:" ✓"}.btn:disabled,button:disabled{opacity:.62;cursor:wait}
@keyframes working{from{transform:translateX(-20%)}to{transform:translateX(185%)}}@media(prefers-reduced-motion:reduce){.install-track:before{animation:none}}
@media(max-width:760px){.business-nav{display:grid!important;grid-template-columns:repeat(auto-fit,minmax(min(100%,135px),1fr));gap:.35rem}.nav-group+.nav-group{margin-top:0}.rail .nav-link{font-size:.83rem;padding:.38rem!important}.top .product-context{display:none}}

.top-actions,.top-shortcuts{display:flex;align-items:center;flex-wrap:wrap;gap:.35rem;justify-content:flex-end}.top-actions{gap:.65rem}.top-shortcuts a{padding:.38rem .53rem;border-radius:.44rem;text-decoration:none;color:#1f4b6c;font-size:.86rem;font-weight:650}.top-shortcuts a:hover,.top-shortcuts a:focus-visible{background:#ebf2f8}.account{position:relative;z-index:2}.account-trigger{display:flex;align-items:center;gap:.55rem;background:#edf3f8;border:1px solid #d8e4ee;border-radius:.56rem;padding:.27rem .48rem;cursor:pointer;list-style:none;line-height:1.18}.account-trigger::-webkit-details-marker{display:none}.account-avatar{display:grid;place-items:center;background:#19486d;color:#fff;border-radius:50%;width:1.85rem;height:1.85rem;font-size:.8rem;font-weight:750}.account-trigger small,.account-identity small{display:block;color:var(--muted);font-size:.72rem}.account-trigger strong{font-size:.86rem}.account[open] .account-chevron{transform:rotate(180deg)}.account-panel{position:absolute;right:0;top:calc(100% + .45rem);width:min(15rem,88vw);padding:.65rem .7rem;background:white;border:1px solid var(--line);border-radius:.65rem;box-shadow:0 .75rem 1.5rem #14273921}.account-identity{padding:.22rem .22rem .62rem;overflow-wrap:anywhere}.account-panel form{padding-top:.52rem;border-top:1px solid var(--line)}.account-panel .logout{width:100%;text-align:left;background:#f9ecea;color:#82271f;font-size:.9rem}.account-panel .logout:hover{background:#f4ddd8}
@media(max-width:970px){.top{align-items:flex-start;flex-wrap:wrap}.top-actions{flex:1 1 auto;align-items:flex-start}}
@media(max-width:600px){.top-actions{width:100%;justify-content:space-between}.top-shortcuts{justify-content:flex-start;flex:1}.top-shortcuts a{font-size:.8rem}.account-panel{right:0}}
/* Le socle possède cette identité visuelle. Les pages des extensions héritent des mêmes repères. */
.rail{background:linear-gradient(165deg,#172f46,#0e2234 62%,#122d3c)}
.brand-cube{background:linear-gradient(145deg,#23567a,#1b705f);color:#fff;box-shadow:0 3px 12px #040f2236}
.top{box-shadow:0 1px 14px #182f4710}
.dash-hero{position:relative;isolation:isolate;overflow:hidden;min-height:10.5rem;align-items:center;padding:clamp(1.1rem,4vw,2.3rem);border-radius:1.15rem;background:radial-gradient(ellipse at 95% 15%,#226c65 0%,transparent 49%),linear-gradient(130deg,#142d48,#184360);color:#fff;box-shadow:0 12px 28px #17314a25}
.dash-hero::after{content:"";pointer-events:none;position:absolute;z-index:-1;right:-2rem;bottom:-6rem;width:21rem;height:21rem;border-radius:50%;border:1px solid #ffffff50;box-shadow:0 0 0 2rem #f2fffc10,0 0 0 4rem #f2fffc0b}
.dash-hero .eyebrow,.dash-hero p{color:#d3efed}.dash-hero p{margin-bottom:0}.dash-hero .pill{background:#e9f6f2;color:#1a5147}
.dash-card,.quick-link,.tile,.account-trigger{transition:box-shadow .2s ease,border-color .2s ease,transform .2s ease}
.quick-link:hover,.tile:hover{transform:translateY(-2px);box-shadow:0 6px 18px #162f4817}
.dash-card{box-shadow:0 4px 12px #162f480b}.login-wrap>.paper{box-shadow:0 16px 50px #182f4821}
.login-intro{margin:-.25rem -.25rem 1.25rem;padding:1.3rem;border-radius:.8rem;color:#fff;background:radial-gradient(circle at 100% 0%,#246c61,transparent 61%),#173551}
.login-intro h1{margin:.1rem 0 .6rem}.login-intro p,.login-intro .eyebrow{color:#d6efed;margin:0}.login-intro .eyebrow{margin-bottom:.5rem}
.rail .brand-cube svg{display:block}
.paper select{width:100%;max-width:100%;border:1px solid var(--line);border-radius:.5rem;padding:.6rem;background:var(--paper);color:var(--ink);font:inherit}
@media(prefers-reduced-motion:reduce){.dash-card,.quick-link,.tile,.account-trigger{transition:none}.quick-link:hover,.tile:hover{transform:none}}
.login-wrap:has(.login-composition){max-width:68rem;margin:clamp(1rem,6vh,4.5rem) auto}
.login-wrap>.paper:has(.login-composition){padding:0;border:0;overflow:hidden;border-radius:1.3rem}
.login-composition{display:grid;grid-template-columns:1.12fr 1fr;min-height:32rem}
.login-art-panel{display:flex;flex-direction:column;position:relative;isolation:isolate;overflow:hidden;background:radial-gradient(ellipse at 88% 80%,#276a63 0,transparent 52%),linear-gradient(155deg,#10283f 5%,#194560);padding:clamp(1.35rem,4vw,2.5rem);color:#fff}
.login-wordmark{display:flex;gap:.65rem;align-items:center;color:#fff;font-weight:850;letter-spacing:-.015em;font-size:1.15rem}
.login-wordmark span{display:grid;place-items:center;background:#a9e9d9;color:#183f50;border-radius:.62rem;width:2.05rem;height:2.05rem}
.login-art-copy{margin-top:1.6rem;position:relative;z-index:1}
.login-art-copy p{color:#fff;font-size:clamp(1.75rem,4vw,2.75rem);font-weight:770;line-height:1.08;letter-spacing:-.04em;margin:0 0 .6rem}
.login-art-copy small{font-size:.98rem;color:#d2ebec}
.login-art-panel .erp-art{position:relative;align-self:center;width:min(124%,35rem);height:auto;margin:auto -9% -1.6rem}
.login-form-panel{align-self:center;padding:clamp(1.45rem,5vw,3.35rem)}
.login-form-panel form button{width:100%;min-height:2.8rem;margin-top:.45rem}
.dash-hero{min-height:12.25rem;background:linear-gradient(115deg,#132d46 0%,#194762 65%,#236760 100%);animation:afree-appear .48s ease-out both}
.dash-hero::after{display:none}
.dash-art{position:absolute;z-index:-1;inset:-50% 0 -50% 35%;display:flex;justify-content:flex-end;align-items:center;pointer-events:none;opacity:.53;mask-image:linear-gradient(90deg,transparent,#000 29%)}
.dash-art .erp-art{width:min(100%,33rem);height:auto}
.dash-hero-copy{min-width:0}.dash-hero>.pill{align-self:flex-start;margin-top:.3rem;z-index:1}
.dash-card,.dash-quick{animation:afree-appear .44s ease-out both}
.dash-card:nth-child(2){animation-delay:75ms}.dash-card:nth-child(3){animation-delay:125ms}.dash-card:nth-child(4){animation-delay:175ms}
.erp-art-note{animation:afree-float 4s ease-in-out 2 both}
.erp-art-note-delayed{animation-delay:.35s}
@keyframes afree-float{0%,100%{transform:translateY(0)}50%{transform:translateY(-6px)}}
@keyframes afree-appear{from{opacity:.58;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
@media(max-width:680px){.login-composition{grid-template-columns:1fr;min-height:0}.login-art-panel{min-height:10.7rem;padding:1.15rem}.login-art-copy{margin-top:1rem}.login-art-copy p{font-size:1.6rem}.login-art-copy small{font-size:.9rem}.login-art-panel .erp-art{position:absolute;right:-4rem;bottom:0;width:16rem;opacity:.25;margin:0;z-index:-1}.dash-art{inset:-15% -18% -20% 32%;opacity:.34}.dash-hero{min-height:9.2rem}.dash-hero>.pill{margin-top:0}}
@media(prefers-reduced-motion:reduce){.dash-hero,.dash-card,.dash-quick,.erp-art-note{animation:none}}
.extension-heading .pill{align-self:flex-start;white-space:nowrap}
.extension-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(min(100%,240px),1fr));gap:1rem}
.extension-card{display:flex;flex-direction:column;overflow:hidden;min-width:0;background:#fff;border:1px solid var(--line);border-radius:1rem;text-decoration:none;color:var(--ink);transition:transform .18s ease,box-shadow .18s ease,border-color .18s ease}
.extension-card:hover,.extension-card:focus-visible{transform:translateY(-3px);border-color:#6b9eb6;box-shadow:0 12px 25px #17354a20}
.extension-art{--extension-bg:#eaf3fa;--extension-fill:#b8d9ea;--extension-stroke:#2c5878;background:linear-gradient(145deg,var(--extension-bg),#fff);height:8rem;display:grid;place-items:center;overflow:hidden}
.extension-art.tone-mint{--extension-bg:#e5f3ed;--extension-fill:#b3ded2;--extension-stroke:#256457}
.extension-art.tone-plum{--extension-bg:#efeaf6;--extension-fill:#dccbec;--extension-stroke:#67467f}
.extension-art.tone-sand{--extension-bg:#f8f0e3;--extension-fill:#ebd3aa;--extension-stroke:#80572d}
.extension-art svg{width:10.25rem;height:auto;stroke:var(--extension-stroke);stroke-width:2;transition:transform .22s ease}.extension-card:hover svg{transform:scale(1.045)}
.extension-card-copy{display:flex;flex-direction:column;flex:1;padding:.95rem 1rem 1.05rem}.extension-card-copy h2{font-size:1.05rem;margin:0}.extension-card-copy p{flex:1;margin:.38rem 0 .65rem;font-size:.91rem}.extension-card-more{display:flex;justify-content:space-between;gap:.5rem;color:var(--accent);font-size:.88rem;font-weight:730;border-top:1px solid var(--line);padding-top:.55rem}
.extension-empty{grid-column:1/-1}.extension-install-art{max-width:14rem;margin-bottom:1rem;border-radius:.75rem}.extension-install-art .extension-art{border-radius:inherit}
@media(prefers-reduced-motion:reduce){.extension-card,.extension-art svg{transition:none}.extension-card:hover,.extension-card:hover svg{transform:none}}
.extension-art-photo{height:9.5rem}
.extension-art-photo img{display:block;width:100%;height:100%;min-height:0;object-fit:cover;object-position:50% 44%;transition:transform .22s ease}
.extension-card:hover .extension-art-photo img{transform:scale(1.035)}
.extension-install-art .extension-art-photo{height:auto;aspect-ratio:16/9}
@media(prefers-reduced-motion:reduce){.extension-art-photo img{transition:none}.extension-card:hover .extension-art-photo img{transform:none}}
.afree-back-bar{position:sticky;top:.5rem;z-index:5;width:max-content;margin:0 0 .85rem}
.afree-back-link{display:inline-flex;align-items:center;gap:.4rem;min-height:2.55rem;padding:.32rem .72rem;background:#fff;border:1px solid #bccedb;border-radius:.55rem;box-shadow:0 2px 8px #17365022;color:#183954;font-weight:700;text-decoration:none}
.afree-back-link:hover{background:#eaf3f9}.afree-back-link:focus-visible{outline:2px solid #176c63;outline-offset:2px}
@media print{.afree-back-bar{display:none}}
/* afree-independent-rail */
@media (min-width:761px){
    .shell>.rail{align-self:start;position:sticky;top:0;height:100vh;height:100dvh;box-sizing:border-box;overflow-y:auto;overscroll-behavior-y:contain;scrollbar-width:thin;scrollbar-color:#587487 transparent}
}
@media print{.shell>.rail{position:static;height:auto;overflow:visible}}
</style><link rel="stylesheet" href="{{ asset('css/fond-papeterie-apercu.css') }}?v=8"></head><body class="afree-wallpaper-preview{{ request()->routeIs('afree.home') ? ' afree-decor-home' : '' }}">
@include('afree::layouts.wallpaper-birds')
@auth
@php($org = request()->attributes->get('organization_id'))
@if(is_string($org))
@php($lifecycle = app(\Afree\Base\Modules\ModuleLifecycle::class))
@php($flow = app(\Afree\Base\Modules\ExtensionFlow::class))
@php($uid = (int)auth()->id())
@php($canManage = $lifecycle->permitted($uid,$org,'afree.modules.manage'))

@php($allowed = $lifecycle->visible($uid,$org))
@php($nav = app(\Afree\Base\Modules\WorkspaceNavigation::class))
<div class="shell">
<aside class="rail">
<a class="brand" href="{{ route('afree.home') }}"><span class="brand-cube" aria-hidden="true"><svg viewBox="0 0 28 28" width="23" height="23" fill="none"><path d="M5 22 13.8 5l8.8 17M8.8 16h10" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"/><path d="M22 7h3m-1.5-1.5v3" stroke="#a7f3d0" stroke-width="1.5" stroke-linecap="round"/></svg></span>Afree-ERP</a>
<nav aria-label="Navigation principale" class="business-nav">
<div class="nav-group">
@php($canSeeReportingDashboard = isset($allowed['afree_reports']) && \Illuminate\Support\Facades\Route::has('reporting.dashboard') && $lifecycle->permitted($uid, $org, 'reporting.dashboard.read'))
<a class="nav-link overview" href="{{ route($canSeeReportingDashboard ? 'reporting.dashboard' : 'afree.home') }}" @if(request()->routeIs('afree.home', 'reporting.dashboard') || request()->route('tab')==='tableau-de-bord')aria-current="page"@endif>
@include('afree::modules.photo-icon',['name' => $canSeeReportingDashboard ? 'tableau-de-bord' : 'accueil'])
{{ $canSeeReportingDashboard ? 'Tableau de bord' : 'Accueil' }}</a>
</div>
@php($uiRegistry = app(\Afree\Base\Ui\UiExtensionRegistry::class))
@php($canUseWorkspaceTab = fn ($module, $tab) => ! $uiRegistry->hasDeclaredMenus($module) && ($module !== 'afree_catalog' || !\Illuminate\Support\Facades\Route::has('catalog.products.index') || $lifecycle->permitted($uid, $org, 'catalog.product.read')))
@php($workspaceGroups = $nav->visibleGroups($allowed, $canUseWorkspaceTab))
@php($uiMenuGroups = collect($uiRegistry->menusFor($uid, $org, $lifecycle->activeModuleIds($org)))->groupBy(fn ($menu) => $menu->section ?? '')->map(fn ($menus) => $menus->all())->all())
@php($sidebarSections = \Afree\Base\Modules\WorkspaceNavigation::SECTIONS)
@foreach($sidebarSections as $section => $group)
@php($links = $workspaceGroups[$group] ?? [])
@php($sectionMenus = $uiMenuGroups[$section] ?? [])
@if($links !== [] || $sectionMenus !== [])
<div class="nav-group" data-nav-section="{{ $section }}"><div class="nav-label">{{ $group }}</div>
@foreach($links as $link)
<a class="nav-link" href="{{ route('afree.module.page',[$link['module'],$link['tab']]) }}"
@if(request()->route('module')===$link['module'] && request()->route('tab')===$link['tab'])aria-current="page"@endif>
@include('afree::modules.photo-icon',['name' => $link['tab']])
{{ $link['label'] }}</a>
@endforeach
@foreach($sectionMenus as $menu)
@include('afree::layouts.ui-menu-item', ['item' => $menu, 'depth' => 0])
@endforeach
</div>
@endif
@endforeach
@php($uiMenus = collect(array_diff_key($uiMenuGroups, $sidebarSections))->flatten(1)->all())
@if($uiMenus !== [])
<div class="nav-group" data-ui-menus><div class="nav-label">Modules actifs</div>
@foreach($uiMenus as $menu)
@include('afree::layouts.ui-menu-item', ['item' => $menu, 'depth' => 0])
@endforeach
</div>
@endif
</nav>
</aside>
<div class="workspace">
<header class="top">
<p>Afree-ERP <span class="product-context">· Espace de travail</span></p>
<div class="top-actions">
<nav class="top-shortcuts afree-photo-shortcuts" aria-label="Raccourcis de l’espace">
<a href="{{ route('afree.module.page','afree_org') }}">@include('afree::modules.photo-icon',['name' => 'organisation', 'size' => 20])<span>Organisation</span></a>
@if($canManage)<a href="{{ route('afree.modules.index') }}">@include('afree::modules.photo-icon',['name' => 'extensions', 'size' => 20])<span>Télécharger les extensions</span></a><a href="{{ route('afree.modules.installed') }}">@include('afree::modules.photo-icon',['name' => 'extensions-installees', 'size' => 20])<span>Extensions installées</span></a>@endif
@if(isset($allowed['afree_reports']))
@if(!\Illuminate\Support\Facades\Route::has('reporting.reports.index') || $lifecycle->permitted($uid, $org, 'reporting.report.run'))
<a href="{{ route('afree.module.page',['afree_reports','rapports']) }}">@include('afree::modules.photo-icon',['name' => 'rapports', 'size' => 20])<span>Consulter les rapports</span></a>
@endif
<a href="{{ route('afree.module.page',['afree_reports','alertes']) }}">@include('afree::modules.photo-icon',['name' => 'alertes', 'size' => 20])<span>Voir les alertes</span></a>
@endif
</nav>
<details class="account">
<summary class="account-trigger" aria-label="Profil de {{ auth()->user()->name }}">
@php($hasAccountPhoto=\Illuminate\Support\Facades\DB::table('base_profile_photos')->where('user_id',$uid)->exists())
<span class="account-avatar" aria-hidden="true">@if($hasAccountPhoto)<img src="{{ route('afree.profile.photo') }}" alt="" width="32" height="32" style="width:100%;height:100%;object-fit:cover;border-radius:inherit">@else{{ \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr(auth()->user()->name,0,1)) }}@endif</span>
<span><small>Profil</small><strong>{{ auth()->user()->name }}</strong></span><span class="account-chevron" aria-hidden="true">⌄</span>
</summary>
<div class="account-panel">
<div class="account-identity"><strong>{{ auth()->user()->name }}</strong>
@php($profileRoles=app(\Afree\Base\Tenancy\OrganizationContext::class)->roleLabels($uid,$org))
@if(auth()->user()->username)<small>Identifiant : {{ auth()->user()->username }}</small>@endif
<small>Rôle : {{ $profileRoles ? implode(', ',$profileRoles) : 'Non attribué' }}</small>
<small>E-mail : {{ auth()->user()->email ?: 'Non renseigné' }}</small>
<small>Téléphone : {{ auth()->user()->contact_phone ?: 'Non renseigné' }}</small>
<a class="quiet-link" href="{{ route('afree.profile.settings') }}">Paramètres</a>
<button class="secondary" type="button" data-bird-toggle hidden>Mettre en pause les animations du décor</button>
</div>
<form method="post" action="{{ route('afree.logout') }}">@csrf<button class="logout" type="submit">Se déconnecter</button></form>
</div>
</details>
</div>
</header>
<main class="main" id="contenu">
@unless(request()->routeIs('afree.home') || (request()->route('module') === 'afree_reports' && request()->route('tab') === 'tableau-de-bord'))
<div class="afree-back-bar">
<a class="afree-back-link" href="{{ route('afree.home') }}" data-afree-back><span aria-hidden="true">←</span> Retour</a>
</div>
<script src="{{ asset('js/afree-back.js') }}" defer></script>
@endunless
@if(session('module_status'))<p class="notice" role="status">{{ session('module_status') }}</p>@endif
@yield('content')
</main>
</div></div>
@else
<header class="public-head afree-public-decor"><a class="brand" href="{{ route('afree.index') }}">Afree-ERP</a>@unless(request()->routeIs('afree.first-start'))<button class="secondary" type="button" data-bird-toggle hidden>Mettre en pause les animations du décor</button>@endunless</header>
<main class="login-wrap"><div class="paper">@yield('content')</div></main>
@endif
@else
<header class="public-head afree-public-decor"><a class="brand" href="{{ route('afree.index') }}">Afree-ERP</a>@unless(request()->routeIs('afree.first-start'))<button class="secondary" type="button" data-bird-toggle hidden>Mettre en pause les animations du décor</button>@endunless</header>
<main class="login-wrap"><div class="paper">@yield('content')</div></main>
@endauth
</body></html>

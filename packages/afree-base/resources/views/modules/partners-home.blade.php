<style>
.pt-home{display:grid;gap:1.15rem}
.pt-home h1,.pt-home h2,.pt-home p{margin:0}
.pt-home-lead{isolation:isolate;position:relative;display:grid;align-items:center;min-height:13rem;padding:clamp(1.25rem,4vw,2.5rem);overflow:hidden;border-radius:1.2rem;background:#112d40;color:#fff;box-shadow:0 14px 34px #112d4026}
.pt-home-lead::after{content:"";position:absolute;inset:0;z-index:-2;background:var(--pt-home-image) right 48% center/auto 150% no-repeat}
.pt-home-lead::before{content:"";position:absolute;inset:0;z-index:-1;background:linear-gradient(90deg,#112d40 12%,#112d40f5 44%,#112d4060 78%,#112d4028)}
.pt-home-lead strong{color:#a4e7d6;font-size:.72rem;text-transform:uppercase;letter-spacing:.15em}
.pt-home-lead h1{color:#fff;font-size:clamp(2rem,4vw,3.25rem);line-height:1.06;margin:.55rem 0}
.pt-home-lead p{color:#e5eef0;max-width:30rem;font-size:1rem;line-height:1.55}
.pt-home-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:1rem}
.pt-home-card{--pt-accent:#165581;--pt-tint:#edf6fc;display:grid;gap:1.05rem;padding:clamp(1rem,3vw,1.55rem);border:1px solid #d7e4ec;border-radius:1.1rem;background:linear-gradient(155deg,var(--pt-tint),#fff 76%);box-shadow:0 7px 20px #182d3c10;transition:box-shadow .18s ease,transform .18s ease}
.pt-home-card[data-kind=suppliers]{--pt-accent:#17644e;--pt-tint:#eaf7f0}
.pt-home-card:hover,.pt-home-card:focus-within{transform:translateY(-2px);box-shadow:0 13px 26px #182d3c1a}
.pt-home-card-head{display:flex;align-items:center;gap:1rem}
.pt-home-card img{width:5.15rem;height:5.15rem;flex:none;object-fit:cover;border-radius:.85rem;border:3px solid #fff;box-shadow:0 4px 13px #152c4426}
.pt-home-card h2{color:#142e40;font-size:1.45rem}
.pt-home-card p{color:#3c5567;font-size:.93rem;line-height:1.45;margin-top:.3rem}
.pt-home-actions{display:flex;gap:.5rem;flex-wrap:wrap}
.pt-home-actions .btn{background:var(--pt-accent);color:#fff;border:1px solid var(--pt-accent);border-radius:.65rem;padding:.55rem .85rem}
.pt-home-actions .pt-home-create{background:#fff;color:var(--pt-accent)}
.pt-home-footer{justify-self:start;background:#fffc;padding:.45rem .7rem;border-radius:.45rem}
@media(max-width:720px){.pt-home-grid{grid-template-columns:1fr}.pt-home-lead::after{background-size:auto 112%}.pt-home-lead::before{background:linear-gradient(90deg,#112d40 16%,#112d40e8 63%,#112d4073)}}
@media(prefers-reduced-motion:reduce){.pt-home-card{transition:none}.pt-home-card:hover,.pt-home-card:focus-within{transform:none}}
</style>
@php
    $partnerGate = app(\Afree\Partners\Security\PartnersGate::class);
    $partnerUserId = (int) auth()->id();
    $partnerOrganizationId = (string) request()->attributes->get('organization_id');
@endphp
<div class="pt-home">
    <header class="pt-home-lead" style="--pt-home-image:url('{{ asset('images/afree/extensions/afree_partners.webp') }}')">
        <div>
            <strong>Votre carnet d’adresses</strong>
            <h1>Partenaires</h1>
            <p>Retrouvez les personnes et les entreprises avec qui vous vendez ou achetez.</p>
        </div>
    </header>
    <div class="pt-home-grid">
        @foreach([
            ['clients', 'nouveau-client', 'customers', 'customer', 'Clients', 'Retrouvez les personnes et les entreprises à qui vous vendez.', 'Voir les clients', 'Ajouter un client'],
            ['fournisseurs', 'nouveau-fournisseur', 'suppliers', 'supplier', 'Fournisseurs', 'Retrouvez les coordonnées de vos fournisseurs pour vos achats.', 'Voir les fournisseurs', 'Ajouter un fournisseur'],
        ] as [$list, $create, $kind, $role, $title, $copy, $browse, $add])
        <section class="pt-home-card" data-kind="{{ $kind }}">
            <div class="pt-home-card-head">
                <img src="{{ asset('images/afree/onglets/'.$list.'.webp') }}" alt="" width="96" height="96">
                <div><h2>{{ $title }}</h2><p>{{ $copy }}</p></div>
            </div>
            <div class="pt-home-actions">
                @if(isset($tools[$list]) && $partnerGate->allows($partnerUserId, $partnerOrganizationId, \Afree\Partners\Security\PartnersGate::code($role, 'read')))<a class="btn" href="{{ $tools[$list]['url'] }}">{{ $browse }} <span aria-hidden="true">→</span></a>@endif
                @if(isset($tools[$create]) && $partnerGate->allows($partnerUserId, $partnerOrganizationId, \Afree\Partners\Security\PartnersGate::code($role, 'create')))<a class="btn pt-home-create" href="{{ $tools[$create]['url'] }}"><span aria-hidden="true">+</span> {{ $add }}</a>@endif
            </div>
        </section>
        @endforeach
    </div>
    @if(app(\Afree\Base\Modules\ModuleLifecycle::class)->permitted((int)auth()->id(),request()->attributes->get('organization_id'),'afree.modules.manage'))
    <a class="quiet-link pt-home-footer" href="{{ route('afree.modules.removal',$module['id']) }}">Désinstaller cette extension</a>
    @endif
</div>

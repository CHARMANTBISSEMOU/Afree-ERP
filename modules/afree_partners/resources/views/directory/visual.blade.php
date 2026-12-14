{{-- Ajustements visuels de l'annuaire et chargement du script de repères s'il est installé. --}}
<style>
.pt-workspace{--pt-tone:#1b547b;--pt-tone-dark:#123d5a;--pt-focus:#eaf5fc}
.pt-workspace.pt-supplier-view{--pt-tone:#1c674d;--pt-tone-dark:#124231;--pt-focus:#e8f6ed}
.pt-workspace .pt-kicker{color:var(--pt-tone)}
.pt-workspace .pt-primary{color:#fff;background:var(--pt-tone);border-radius:2rem;padding:.7rem 1.12rem;box-shadow:0 4px 12px #25495d26}
.pt-workspace .pt-search-action{color:var(--pt-tone-dark);background:white;border:1px solid var(--pt-tone);border-radius:.5rem}
.pt-workspace .pt-link-action{display:inline-flex;gap:.35rem;align-items:center;padding:.33rem .58rem;border-radius:.46rem;color:var(--pt-tone-dark);background:var(--pt-focus);font-weight:680;font-size:.88rem;text-decoration:none;white-space:nowrap}
.pt-workspace .pt-link-action:hover{text-decoration:underline}
.pt-workspace .pt-tabs a{display:inline-flex;align-items:center;gap:.52rem;border:1px solid transparent}
.pt-workspace .pt-tabs a[aria-current=page]{background:var(--pt-focus);border-color:color-mix(in srgb,var(--pt-tone),#fff 78%);box-shadow:none}
.pt-tab-image{display:block;width:2rem;height:2rem;flex:0 0 auto;object-fit:contain}
.pt-workspace .pt-filters{border-radius:.75rem;outline:2px solid transparent;outline-offset:.36rem}
.pt-workspace .pt-filters[data-focused=true]{outline-color:color-mix(in srgb,var(--pt-tone),#fff 66%)}
.pt-workspace .pt-table tbody tr:hover{background:var(--pt-focus)}
.pt-workspace .pt-actions .btn.secondary{border:1px solid var(--pt-line);background:white}
@media(prefers-reduced-motion:no-preference){.pt-workspace .pt-panel,.pt-workspace .pt-hero{animation:none}.pt-workspace .pt-filters{transition:outline-color .18s ease}.pt-workspace .pt-primary,.pt-workspace .pt-link-action,.pt-workspace .pt-search-action{transition:transform .16s ease,box-shadow .16s ease}.pt-workspace .pt-primary:hover,.pt-workspace .pt-link-action:hover{transform:translateY(-2px)}}
</style>
@if(is_file(public_path('js/afree-reperes.js')))<script defer src="{{ asset('js/afree-reperes.js') }}"></script>@endif

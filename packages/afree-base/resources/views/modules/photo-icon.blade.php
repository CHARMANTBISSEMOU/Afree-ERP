@php
    $knownPhotos = ['clients','fournisseurs','prospects','factures','devis','paiements','commandes-fournisseurs','disponibilites','produits','personnel','accueil','tableau-de-bord','organisation','extensions','extensions-installees','rapports','alertes','services','tarifs-speciaux','parametres','categories','unites','taxes','resume','contacts','adresses'];
    $fallbackPhoto = match ($moduleId ?? '') {
        'afree_org' => 'organisation', 'afree_partners' => 'clients', 'afree_crm' => 'prospects',
        'afree_billing' => 'factures', 'afree_sales' => 'devis', 'afree_purchases' => 'commandes-fournisseurs',
        'afree_stock' => 'disponibilites', 'afree_catalog' => 'produits', 'afree_hr' => 'personnel',
        'afree_reports' => 'rapports', default => 'parametres',
    };
    $aliases = ['equipes' => 'personnel', 'employes' => 'personnel', 'avoirs' => 'factures', 'mouvements' => 'disponibilites',
        'creer-facture' => 'factures', 'nouveau-client' => 'clients','nouveau-fournisseur' => 'fournisseurs',
        'nouveau-devis' => 'devis', 'labellisation' => 'categories', 'tax-rates' => 'taxes', 'units' => 'unites'];
    $photo = $aliases[$name] ?? $name;
    if (!in_array($photo, $knownPhotos, true)) { $photo = $fallbackPhoto; }
@endphp
<img class="afree-photo-icon" src="{{ asset('images/afree/onglets/'.$photo.'.webp') }}" width="{{ $size ?? 29 }}" height="{{ $size ?? 29 }}" alt="">

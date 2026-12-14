<?php

use Illuminate\Support\Facades\Route;

// Préfixe /espace/afree_sales déjà appliqué (auth, entreprise active, module actif).
// Ajouter le droit sur chaque route : ->middleware(RequireActiveOrganization::class.':sales.quote.read')
// Chacun n'édite QUE son bloc.

// === Membre 1 : devis ===

// === fin Membre 1 ===

// === Membre 2 : commandes ===

// === fin Membre 2 ===

// === Membre 3 : liaison stock ===

// === fin Membre 3 ===

// === Membre 4 : livraisons ===

// === fin Membre 4 ===

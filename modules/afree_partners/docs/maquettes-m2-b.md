# Maquettes M2-B — Contacts, Adresses et Réglages (tâche B1)

Ce document décrit la structure visuelle et ergonomique des écrans et partials réalisés par M2-B pour le module `afree_partners`. Tous les écrans réutilisent le système de design du module (`.pt-workspace`, `.pt-hero`, `.pt-panel`, `.pt-form-grid`, `.pt-pill`) et s'adaptent sur mobile (`max-width: 760px`).

## 1. Onglet Contacts (`fiche/tabs/contacts.blade.php`)

Intégré dans la section `#contacts` de la fiche partenaire (`fiche/show.blade.php`) :

```text
+----------------------------------------------------------------------+
| Contacts                                                             |
|                                                                      |
| +----------------------------------+ +-----------------------------+ |
| | Aminata Ndiaye  [Contact princ.] | | Paul Mbarga                 | |
| | Directrice                       | | Comptable                   | |
| | direction@acacias.test           | | compta@acacias.test         | |
| | +237 6 99 00 00 01               | | +237 6 99 00 00 02          | |
| | -------------------------------- | | --------------------------- | |
| | ▸ Modifier            [Retirer]  | | ▸ Modifier        [Retirer] | |
| +----------------------------------+ +-----------------------------+ |
|                                                                      |
| +------------------------------------------------------------------+ |
| | Ajouter un contact                                               | |
| | [ Nom complet *           ]  [ Fonction / poste                ] | |
| | [ Adresse e-mail          ]  [ Téléphone                       ] | |
| | [ ] Définir comme contact principal                              | |
| | [ Ajouter le contact ]                                           | |
| +------------------------------------------------------------------+ |
+----------------------------------------------------------------------+
```

- **Lecture seule ou fiche archivée** : le formulaire d'ajout et les boutons Modifier / Retirer sont masqués.
- **Accessibilité** : chaque champ possède un `<label for="...">`, focus visible (`.pt-workspace :focus-visible`), confirmation avant retrait.

## 2. Onglet Adresses (`fiche/tabs/addresses.blade.php`)

Intégré dans la section `#adresses` de la fiche partenaire :

```text
+----------------------------------------------------------------------+
| Adresses                                                             |
|                                                                      |
| +----------------------------------+ +-----------------------------+ |
| | [Facturation] [Par défaut]       | | [Livraison] [Par défaut]    | |
| | 12 rue des Écoles                | | Annexe Akwa, BP 402         | |
| | Quartier Bonapriso               | | Douala, Littoral            | |
| | Douala, Littoral · CM            | | CM                          | |
| | -------------------------------- | | --------------------------- | |
| | ▸ Modifier            [Retirer]  | | ▸ Modifier        [Retirer] | |
| +----------------------------------+ +-----------------------------+ |
|                                                                      |
| +------------------------------------------------------------------+ |
| | Ajouter une adresse                                              | |
| | [ Type: Facturation v     ]  [ Code pays ISO (ex. CM) *        ] | |
| | [ Adresse (ligne 1) *     ]  [ Complément (ligne 2)            ] | |
| | [ Ville *                 ]  [ Région / État                   ] | |
| | [ Code postal / BP        ]                                      | |
| | [ ] Adresse par défaut pour ce type                              | |
| | [ Ajouter l'adresse ]                                            | |
| +------------------------------------------------------------------+ |
+----------------------------------------------------------------------+
```

## 3. Écran Réglages (`/espace/afree_partners/reglages`)

Protégé par la permission `partners.settings.manage`, organisé en deux panneaux côte à côte (empilés sur mobile) :

```text
+----------------------------------------------------------------------+
| Réglages des partenaires                                             |
| Catégories de tiers et conditions de paiement                        |
+----------------------------------------------------------------------+
| +-------------------------------+  +-------------------------------+ |
| | Catégories de partenaires     |  | Conditions de paiement        | |
| | ----------------------------- |  | ----------------------------- | |
| | Écoles         [Actif] ▸ Mod. |  | COMPTANT  Comptant    0 j ... | |
| | Grossistes     [Actif] ▸ Mod. |  | NET30     30 j net   30 j ... | |
| |                               |  | NET60     60 j net   60 j ... | |
| | [ Nom de la catégorie *     ] |  | [ Code * ] [ Délai (j) *    ] | |
| | [ Ajouter une catégorie ]     |  | [ Libellé *                 ] | |
| |                               |  | [ Ajouter une condition ]     | |
| +-------------------------------+  +-------------------------------+ |
+----------------------------------------------------------------------+
```

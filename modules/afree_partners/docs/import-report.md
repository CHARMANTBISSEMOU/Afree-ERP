# Import CSV : traitement des lignes et rapport (tâche D3, partie 1)

Le fichier est lu par `CsvReader` (D1, voir `import-csv.md`) puis traité ligne par ligne par `PartnerImporter`.
Chaque ligne est indépendante : une erreur sur une ligne n'empêche pas l'enregistrement des autres.

## Ordre des contrôles

| # | Contrôle | Résultat si non respecté |
|---|---|---|
| 1 | règles de la ligne (mêmes règles que le formulaire de fiche) | **refusée** (`failed`) |
| 2 | droit de créer chaque rôle demandé (`partners.customer.create` / `partners.supplier.create`) | **refusée**, code `forbidden` |
| 3 | identifiant fiscal déjà utilisé dans l'organisation, ou plus haut dans le fichier | **refusée**, code `duplicate_tax_id` |
| 4 | doublon possible (e-mail, téléphone, nom proche, voir `duplicates.md`) | **mise de côté** (`skipped`), code `possible_duplicate`, avec la référence de la fiche trouvée |
| 5 | création par `CreatePartner` (référence CLI/FRN, événements après validation) | **créée** (`created`) |

Une ligne mise de côté peut être importée en passant `allowPossibleDuplicates = true`.

## Valeurs acceptées pour les colonnes oui / non

oui : `oui`, `o`, `yes`, `y`, `true`, `vrai`, `1`, `x` · non : `non`, `n`, `no`, `false`, `faux`, `0`, cellule vide.
Toute autre valeur est une erreur `invalid_boolean`.

## Codes d'erreur d'une ligne

| Champ | Codes |
|---|---|
| `row` | `column_count`, `possible_duplicate` |
| `name` | `required`, `too_long` (190) |
| `kind` | `invalid` |
| `is_customer`, `is_supplier` | `invalid_boolean` |
| `roles` | `required`, `forbidden` |
| `trade_name`, `tax_id`, `notes` | `too_long` |
| `tax_id` | `duplicate_tax_id` |
| `email`, `phone`, `website` | `invalid` |

## Aperçu et import réel

`dryRun = true` fait tous les contrôles, y compris les doublons à l'intérieur du fichier, mais n'enregistre rien et n'émet aucun événement.
Dans un aperçu, « created » signifie « serait créée » et la référence reste vide.

## Journal `partners_imports`

Une ligne par aperçu ou import : organisation, utilisateur, nom du fichier, totaux, état (`previewed` ou `completed`).
Aucune donnée personnelle des fiches n'y est écrite. Le fichier téléversé et le fichier d'erreurs, stockés en privé et purgés après 24 h, arrivent avec la partie 2.

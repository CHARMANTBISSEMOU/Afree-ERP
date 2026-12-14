# Export CSV des listes (tâche D4)

Télécharge la **liste filtrée** des clients ou des fournisseurs, avec les mêmes filtres et le même tri que l'annuaire.

| Où | Adresse |
|---|---|
| Web | `GET /espace/afree_partners/clients/export` · `GET /espace/afree_partners/fournisseurs/export` |
| API | `GET /api/v1/partners/clients/export` · `GET /api/v1/partners/fournisseurs/export` |

Filtres acceptés (ceux de l'annuaire) : `q`, `status` (ou `state`) = `active` (défaut), `archived`, `all`, `category_id`, `sort` (`name`, `reference`, `status`, `created_at`), `direction` (`asc`, `desc`).
La pagination (`page`, `per_page`) est ignorée : le fichier contient toute la liste filtrée.

## Droits et limites

- Droit de lecture du rôle exporté : `partners.customer.read` pour les clients, `partners.supplier.read` pour les fournisseurs (sinon 403).
- Isolation par organisation : seules les fiches de l'organisation active sont exportées.
- 10 000 fiches au plus par fichier (réglable par `partners.export.max_rows`) ; au-delà, réponse 422 : il faut affiner les filtres.
- 10 téléchargements par minute et par utilisateur.
- Le journal note l'organisation, l'utilisateur, le rôle et le nombre de lignes, jamais le contenu.

## Export volumineux et réimport

Un export contient au plus **10 000 fiches**. L'import CSV accepte au plus **1 000 lignes de données par fichier** (hors en-tête) et 2 Mo.
Pour réimporter un export de plus de 1 000 fiches, découpez-le en plusieurs fichiers de 1 000 lignes de données au plus, recopiez l'en-tête dans chaque fichier et vérifiez que chacun reste sous 2 Mo. Les colonnes `reference`, `status` et `created_at` sont ignorées par l'import.

## Format

UTF-8 avec BOM, séparateur `;`, nom de fichier `clients-AAAA-MM-JJ.csv` ou `fournisseurs-AAAA-MM-JJ.csv`.

Colonnes : `reference;name;kind;is_customer;is_supplier;trade_name;tax_id;email;phone;website;notes;status;created_at`.
Les colonnes de `name` à `notes` sont celles du modèle d'import : le fichier exporté peut être réimporté (les colonnes `reference`, `status` et `created_at` sont ignorées par l'import).
Rôles écrits `oui` / `non`, statut `active` / `archived`, date au format `AAAA-MM-JJ`.

## Protection contre l'injection de formule

Une cellule de texte qui commence par `=`, `+`, `-`, `@`, une tabulation ou un retour chariot reçoit une apostrophe devant (`'=1+1`) : Excel l'affiche comme du texte et ne l'exécute pas.
Seule exception : un numéro de téléphone international composé uniquement de chiffres, espaces, points, parenthèses et tirets (`+237 600 00 00 01`) reste lisible tel quel.

Le lien « Exporter en CSV » est affiché dans les deux annuaires et conserve les filtres et le tri courants. La pagination n'est pas transmise, car l'export porte sur tous les résultats filtrés.

Les routes API sont décrites dans `docs/openapi.yaml` : réponse `text/csv` et codes 401, 403, 404, 422 et 429.

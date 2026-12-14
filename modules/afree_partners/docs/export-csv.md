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

## Format

UTF-8 avec BOM, séparateur `;`, nom de fichier `clients-AAAA-MM-JJ.csv` ou `fournisseurs-AAAA-MM-JJ.csv`.

Colonnes : `reference;name;kind;is_customer;is_supplier;trade_name;tax_id;email;phone;website;notes;status;created_at`.
Les colonnes de `name` à `notes` sont celles du modèle d'import : le fichier exporté peut être réimporté (les colonnes `reference`, `status` et `created_at` sont ignorées par l'import).
Rôles écrits `oui` / `non`, statut `active` / `archived`, date au format `AAAA-MM-JJ`.

## Protection contre l'injection de formule

Une cellule de texte qui commence par `=`, `+`, `-`, `@`, une tabulation ou un retour chariot reçoit une apostrophe devant (`'=1+1`) : Excel l'affiche comme du texte et ne l'exécute pas.
Seule exception : un numéro de téléphone international composé uniquement de chiffres, espaces, points, parenthèses et tirets (`+237 600 00 00 01`) reste lisible tel quel.

## Pour M2-C : lien « Exporter » dans l'annuaire

Dans `resources/views/directory/index.blade.php`, à côté des filtres :

```blade
<a href="{{ route('partners.'.($role === 'customer' ? 'customers' : 'suppliers').'.export', request()->only(['q', 'state', 'status', 'category_id', 'sort', 'direction'])) }}">Exporter en CSV</a>
```

Pour OpenAPI (`docs/openapi.yaml`) : les deux routes API ci-dessus, réponse `text/csv`, codes 401, 403, 422, 429.

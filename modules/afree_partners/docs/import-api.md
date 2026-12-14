# API d'import CSV (tâche D3, partie 2)

Droits : `partners.import.run` pour envoyer ou confirmer ; en plus `partners.customer.create` et/ou `partners.supplier.create` pour les lignes de ce rôle
(une ligne dont le rôle n'est pas autorisé est refusée, code `forbidden`). Format du fichier : `import-csv.md`. Traitement des lignes : `import-report.md`.
Limitation de débit : 20 requêtes POST par minute et par utilisateur.

## Envoyer un fichier

`POST /api/v1/partners/import` (multipart/form-data)

| Champ | Contenu |
|---|---|
| `file` | le fichier .csv (obligatoire, 2 Mo et 1 000 lignes au plus) |
| `dry_run` | `1` : aperçu seulement, rien n'est enregistré (défaut `0`) |
| `allow_possible_duplicates` | `1` : créer aussi les lignes qui ressemblent à une fiche existante (défaut `0`) |

Réponse : **201** pour un import réel, **200** pour un aperçu.

```json
{ "data": {
    "id": "0198…", "file_name": "clients.csv", "status": "completed", "dry_run": false,
    "total_rows": 3, "created_rows": 1, "skipped_rows": 1, "failed_rows": 1,
    "errors_url": "https://…/api/v1/partners/import/0198…/errors",
    "rows": [
      { "line": 2, "name": "Alpha Services", "status": "created", "reference": "CLI-2026-0001", "errors": [] },
      { "line": 3, "name": "", "status": "failed", "reference": null, "errors": [ { "field": "name", "code": "required", "context": null } ] },
      { "line": 4, "name": "Zeta Holding", "status": "skipped", "reference": null, "errors": [ { "field": "row", "code": "possible_duplicate", "context": "CLI-2026-0001" } ] }
    ] } }
```
`errors_url` est `null` quand toutes les lignes sont créées. Dans un aperçu, `created` veut dire « serait créée » et `reference` reste `null`.

## Importer un aperçu

`POST /api/v1/partners/import/{id}/confirm` (champ facultatif `allow_possible_duplicates`) : relit le fichier gardé et crée les fiches. Réponse **200**, même format.

## Fichier d'erreurs

`GET /api/v1/partners/import/{id}/errors` : CSV (UTF-8 avec BOM, séparateur `;`) des lignes mises de côté ou refusées, avec le motif dans la langue de l'utilisateur.
Les cellules commençant par `= + - @` sont neutralisées pour Excel.

## Codes de réponse (format problem+json)

| Code | Cas |
|---|---|
| 401 | non connecté |
| 403 | droit `partners.import.run` manquant, ou import d'un autre utilisateur |
| 404 | import inconnu ou d'une autre organisation ; pas de fichier d'erreurs |
| 409 | aperçu déjà importé |
| 410 | fichier purgé (plus de 24 h) : il faut le renvoyer |
| 422 | fichier refusé en bloc (colonnes, taille, lignes, encodage, guillemets) ou champ invalide ; le texte est dans `errors.file` |
| 429 | trop de requêtes |

## Fichiers privés et purge

Le fichier envoyé et le fichier d'erreurs sont stockés sur le disque privé `local` (`storage/app/private/partner-imports/{organisation}/`), jamais accessibles par une URL directe.
`php artisan partners:purge-imports` supprime ceux de plus de 24 h (`--hours=N`). Le journal `partners_imports` reste (aucune donnée personnelle).

## Confirmation unique

Un aperçu ne peut être importé qu'une fois. `confirm` s'exécute dans une transaction qui verrouille la ligne du journal (`SELECT ... FOR UPDATE`) :
si deux confirmations arrivent en même temps, la seconde attend, relit l'aperçu déjà « completed » et répond **409** sans créer de fiche.

## Branchement (fait, avec l'accord de M2-A, M2-C et M2-E)

- `src/PartnersServiceProvider.php` déclare `partners:purge-imports` (M2-A).
- `module.json` : `"schedules": [ { "command": "partners:purge-imports", "cron": "0 * * * *" } ]` (M2-E).
- `docs/openapi.yaml` décrit `/import`, `/import/{id}/confirm` et `/import/{id}/errors` (M2-C).

Le module enregistre la purge toutes les heures dans le planificateur Laravel. En deploiement, lancer `php artisan schedule:run` chaque minute.

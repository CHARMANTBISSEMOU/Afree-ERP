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

### Découper un export en lots de 1 000 lignes

Ne découpez pas le fichier ligne par ligne (avec un éditeur de texte ou un `split` de système) : une cellule `notes` peut contenir un retour à la ligne entre guillemets, et la couper rendrait une ligne invalide.
Le script ci-dessous lit le CSV pour de bon, recopie l'en-tête et le BOM UTF-8 dans chaque lot, et écrit `export-lot-1.csv`, `export-lot-2.csv`, etc. à côté du fichier d'origine.

1. Enregistrez le script sous `split-csv.php`.
2. Lancez-le (PHP 8.2 ou plus, comme le projet) : `php split-csv.php clients-2026-12-14.csv`
3. Importez les lots un par un (`POST /api/v1/partners/import`). Faites d'abord un aperçu (`dry_run=1`) sur chaque lot.

Un export de 10 000 fiches donne 10 lots. Un lot de 1 000 lignes reste en général très en dessous de 2 Mo ; si ce n'est pas le cas, passez une taille plus petite : `php split-csv.php clients.csv 500`.
Importez les lots dans l'ordre : une fois un lot importé pour de bon, ses fiches comptent comme existantes et un doublon dans le lot suivant est mis de côté (`possible_duplicate`). Un simple aperçu n'enregistre rien et ne détecte donc pas les doublons entre lots.

```php
<?php

// Découpe un export CSV des partenaires en fichiers de 1 000 lignes de données, en recopiant l'en-tête.
// Usage : php split-csv.php export.csv [lignes_par_fichier]   (1 000 par défaut)
// Fichiers créés à côté de l'export : export-lot-1.csv, export-lot-2.csv, ...
// Lecture CSV réelle (fgetcsv) : une cellule « notes » qui contient un retour à la ligne n'est jamais coupée en deux.

declare(strict_types=1);

$source = $argv[1] ?? null;
$size = (int) ($argv[2] ?? 1000);
if ($source === null || ! is_file($source) || $size < 1 || $size > 1000) {
    fwrite(STDERR, "Usage : php split-csv.php export.csv [lignes_par_fichier <= 1000]\n");
    exit(1);
}

$in = fopen($source, 'rb');
$bom = fread($in, 3);
if ($bom !== "\xEF\xBB\xBF") {
    rewind($in);
}
$header = fgetcsv($in, null, ';', '"', '');
if ($header === false) {
    fwrite(STDERR, "Fichier vide.\n");
    exit(1);
}

$base = preg_replace('/\.csv$/i', '', $source);
$out = null;
$batch = 0;
$rows = 0;
while (($row = fgetcsv($in, null, ';', '"', '')) !== false) {
    if ($row === [null]) {
        continue; // ligne vide
    }
    if ($out === null || $rows === $size) {
        if ($out !== null) {
            fclose($out);
        }
        $batch++;
        $out = fopen($base.'-lot-'.$batch.'.csv', 'wb');
        fwrite($out, "\xEF\xBB\xBF");
        fputcsv($out, $header, ';', '"', '');
        $rows = 0;
    }
    fputcsv($out, $row, ';', '"', '');
    $rows++;
}
if ($out !== null) {
    fclose($out);
}
fclose($in);
echo $batch.' fichier(s) créé(s).'.PHP_EOL;
```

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

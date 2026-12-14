# Détection des doublons possibles (tâche D2)

Le détecteur signale une **ressemblance** ; il ne refuse jamais rien. Le doublon d'identifiant fiscal reste refusé par `CreatePartner` (409 `partners.duplicate_tax_id`).

## Ce qui est comparé

| Raison | Règle |
|---|---|
| `email` | même adresse, sans tenir compte de la casse ni des espaces |
| `phone` | mêmes 9 derniers chiffres : « +237 600 00 00 01 », « 00237600000001 » et « 600000001 » sont identiques ; moins de 6 chiffres : ignoré |
| `name` | nom proche après nettoyage (minuscules, sans accents, ponctuation, mots vides « le / la / de… » ni forme juridique « SARL / SA / ETS… ») : identique, mêmes mots dans un autre ordre, ou 1 à 3 lettres d'écart (noms de 5 lettres et plus) |

Les fiches archivées sont comparées aussi (elles sont signalées « archivée »). Une autre organisation n'est jamais comparée.

## Pièces du module

| Pièce | Rôle |
|---|---|
| `Domain/Duplicates/DuplicateRules` | règles pures (normalisation, proximité des noms) |
| `Application/Duplicates/DuplicateIndex` | index en mémoire ; sert aussi à l'import (D3) : on y ajoute les lignes du fichier au fur et à mesure |
| `Application/Duplicates/DuplicateDetector` | construit l'index d'une organisation depuis la base |
| `Application/Duplicates/DuplicateAlert` | résultats filtrés selon les droits de lecture de l'utilisateur |
| `resources/views/fiche/alerts/duplicates.blade.php` | alerte affichée par `fiche/show.blade.php` (déjà branchée par M2-A) |

## Utilisation par l'import (D3)

```php
$index = $detector->indexFor($organizationId);
$matches = $index->find(DuplicateCandidate::of($name, $email, $phone));
if ($matches === []) {
    $index->add(DuplicateEntry::make('ligne:'.$row->line, 'ligne '.$row->line, $name, 'active', $roles, $email, $phone));
}
```

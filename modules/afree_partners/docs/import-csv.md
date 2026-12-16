# Import CSV des partenaires — format (tâche D1)

Pour importer des clients depuis l'interface, ouvrez **Clients → Importer des clients CSV**.
Le parcours affiche un aperçu, puis demande confirmation avant de créer les fiches dans l'organisation active.
Modèle clients : `resources/templates/partners_customers_import_modele.csv`.

L'API générique reste disponible sur `POST /api/v1/partners/import` ; l'interface clients utilise
`POST /api/v1/partners/import/clients` et `POST /api/v1/partners/import/clients/{id}/confirm`.

## Règles du fichier

| Règle | Valeur |
|---|---|
| Extension | `.csv` |
| Encodage | UTF-8 (avec ou sans BOM, comme l'exporte Excel) |
| Séparateur | `;` ou `,` (détecté sur la ligne d'en-tête) |
| Taille maximale | 2 Mo |
| Lignes de données | 1 000 au plus (hors en-tête) |
| Ligne 1 | en-tête obligatoire (majuscules et espaces autour ignorés) |
| Lignes vides | ignorées |
| Colonnes inconnues | ignorées |
| Numéro de ligne dans les rapports | l'en-tête est la ligne 1 |

## Colonnes

| Colonne | Obligatoire | Contenu |
|---|---|---|
| `name` | oui | raison sociale ou nom (190 caractères max) |
| `is_customer` | oui | `oui`/`non`, `1`/`0`, `true`/`false` |
| `is_supplier` | oui | idem ; au moins un des deux rôles doit être vrai ; l'interface d'import clients exige `non` |
| `kind` | non | `company` (défaut) ou `individual` |
| `trade_name` | non | nom commercial |
| `tax_id` | non | identifiant fiscal (normalisé en majuscules) |
| `email` | non | adresse e-mail |
| `phone` | non | téléphone |
| `website` | non | site web |
| `notes` | non | notes libres |

## Refus du fichier entier (aucune ligne importée)

| Code | Cause |
|---|---|
| `partners.import.not_csv` | extension autre que .csv |
| `partners.import.file_too_large` | plus de 2 Mo |
| `partners.import.too_many_rows` | plus de 1 000 lignes de données |
| `partners.import.empty_file` | fichier vide ou en-tête seul |
| `partners.import.invalid_encoding` | texte non UTF-8 |
| `partners.import.invalid_quoting` | guillemets CSV mal placés ou non fermés (ligne physique signalée) |
| `partners.import.missing_columns` | colonne obligatoire absente |
| `partners.import.duplicate_columns` | même colonne deux fois |
| `partners.import.unreadable` | fichier illisible |

Une ligne dont le nombre de colonnes ne correspond pas à l'en-tête n'arrête pas la lecture :
elle est marquée `partners.import.column_count` et sera rejetée dans le rapport (D3).

## Ce que D1 ne fait pas

La validation métier de chaque ligne (rôle, e-mail valide, doublon, création) relève de D2 et D3.
Le lecteur ne touche pas à la base de données.

# Afree-ERP · Catalogue M03

Le module `afree_catalog` requiert `afree_base ^1.0`. Les huit migrations préparent les tables partagées. Le socle résout l’entreprise à partir de la session et vérifie l’adhésion active. Les clés étrangères composites contraignent chaque lien à cette entreprise. L’état d’activation est propre à chaque entreprise et la désactivation conserve les lignes.

## Installation et droits

1. Depuis le clone de recette, configurez une **base dédiée** et exécutez `php artisan migrate`, puis `php artisan afree:modules:list`.
2. Depuis **Extensions**, installez **Catalogue**. Le socle donne au rôle administrateur le droit de visibilité `afree.modules.afree_catalog.read`. Une fois le droit catalog.product.read attribué (étape suivante), le menu **Produits et services** ouvre `/espace/afree_catalog/produits`. Les onglets internes ouvrent les Services et les Paramètres. Le raccourci `/espace/afree_catalog/nouveau-produit` est raccordé.
3. Enregistrez les droits par `php artisan catalog:permissions`. Attribuez explicitement les droits voulus à un rôle existant. Les rôles du socle sont partagés par l’ensemble des entreprises de la base. Exemple pour un administrateur de recette :

```powershell
php artisan catalog:permissions --role=admin --grant=catalog.product.read --grant=catalog.product.create --grant=catalog.product.update --grant=catalog.product.archive --grant=catalog.price.update --grant=catalog.category.manage --grant=catalog.unit.manage --grant=catalog.taxrate.manage
php artisan catalog:permissions --role=admin --grant=catalog.cost.read
```

- `catalog.product.read` ouvre les listes, fiches et lectures tarifaires. `catalog.product.create`, `catalog.product.update` et `catalog.product.archive` autorisent chacun leur propre action.
- `catalog.price.update` autorise l’écriture du prix, de la devise et de la taxe d’un article, ainsi que la gestion des listes et règles. Une création sans ce droit utilise le prix par défaut de **0.00 XAF**.
- `catalog.taxrate.manage`, `catalog.category.manage` et `catalog.unit.manage` autorisent la gestion des paramètres correspondants.
- `catalog.cost.read` rend le coût accessible dans le HTML et les réponses JSON. L’écriture du coût exige aussi `catalog.price.update`.
- Le menu général exige la visibilité de l’extension et le droit métier catalog.product.read. Le serveur contrôle également les droits sur les pages et actions directes. La page racine /espace/afree_catalog relève du socle.

Créez un produit ou un service. Ajoutez au besoin une catégorie, une unité ou une taxe sans quitter sa fiche. Recherchez par libellé, référence interne ou code-barres. Le bouton Scanner utilise la caméra si elle est compatible. Le code-barres exact préserve les zéros initiaux. Choisissez un préfixe unique dans la catégorie (par exemple CAH) pour générer CAH-0001, CAH-0002, etc. Un changement du préfixe ne renomme pas les fiches existantes. Le SKU est mis en majuscules après suppression des espaces périphériques. Chaque SKU et code-barres renseigné reste réservé dans son entreprise après archivage. Les références archivées sont consultables depuis le filtre **Archivés**, et leurs mutations et nouvelles résolutions sont fermées. Une photo JPG, PNG ou WebP (1 Mo, 3000 × 3000 pixels maximum) est facultative. Elle se gère sur la fiche, reste privée dans la base de l’entreprise et n’alourdit pas les listes ou les contrats. Les listes présentent aussi catégorie, unité et taxe, avec un tri facultatif. Le Catalogue ne gère aucune quantité physique.

## Contrats à injecter

Les quatre interfaces se trouvent dans `Afree\Catalog\Contracts\Services`, les DTO immuables dans `Afree\Catalog\Contracts\Dto`. Chaque appel reçoit l’UUID de l’entreprise de confiance du module appelant. Il faut gérer l’autorisation métier côté appelant et fournir un instantané des montants dans les documents qui en ont besoin.

- `ProductQuery::findActive(string $organizationId, string $productId): ?ProductSummary` et `findHistorical(string $organizationId, string $productId): ?ProductSummary` lisent l’article par UUID. La lecture historique accepte les références archivées et renvoie l’état courant de leur fiche.
- `findActiveBySku(string $organizationId, string $sku): ?ProductSummary` normalise le SKU. `searchActive(string $organizationId, string $search, int $limit = 20): array` renvoie une liste de DTO triée par nom puis UUID, plafonnée à 100, avec recherche partielle sur le nom et le SKU, et égalité sur le code-barres. `ProductSummary` expose `id`, `sku`, `name`, `type`, `unitId`, `barcode`, `archived`. `isStockable()` vaut vrai pour `stockable` et `consumable` selon la convention actuelle du contrat. Le type `service` vaut faux.
- `PriceResolver::resolve(string $organizationId, string $productId, string $quantity, DateTimeImmutable $date, ?string $customerId = null): ?ApplicablePrice`. La quantité décimale positive admet jusqu’à 9 chiffres entiers et 3 décimales. Une quantité invalide lève `InvalidArgumentException`. Un article absent ou archivé renvoie `null`. Le DTO expose `unitPriceExclTax`, `unitTax`, `unitPriceInclTax`, `taxRate`, `currency`, `source`, `priceListId` et `ruleId`.
- `TaxRateQuery::findTaxRate(string $organizationId, string $taxRateId): ?TaxRateSummary` renvoie `id`, `name`, `rate`, avec un taux en pourcentage à trois décimales.
- `UnitQuery::findUnit(string $organizationId, string $unitId): ?UnitSummary` renvoie `id`, `code` et `name`. Une référence inconnue dans l’entreprise renvoie `null`.

```php
// Stocks : valider une nouvelle référence et lire son unité de catalogue.
$article = $products->findActive($organizationId, $productId);
$unit = $article?->isStockable() ? $units->findUnit($organizationId, $article->unitId) : null;

// Ventes : prix unitaire à la date du document et pour le seuil de quantité.
$price = $prices->resolve($organizationId, $productId, '10.000', new DateTimeImmutable('2026-12-12'), $customerId);

// Achats : retrouver le libellé et l’unité d’une ligne existante, même archivée.
$article = $products->findHistorical($organizationId, $productId);
$unit = $article ? $units->findUnit($organizationId, $article->unitId) : null;
```

`ProductCreated`, `ProductUpdated`, `ProductPriceChanged` et `ProductArchived` se trouvent dans `Afree\Catalog\Contracts\Events`. Chaque constructeur reçoit `(string $organizationId, string $productId)`. Les événements sont livrés après le commit de la transaction extérieure. Un rollback les annule. Un changement de règle, de priorité ou de taux applicable peut aussi déclencher `ProductPriceChanged`. Les consommateurs doivent relire le catalogue ou leur propre instantané selon le métier.

Les tests consommateurs peuvent binder explicitement `tests/CatalogContractDouble.php` sur les interfaces. Le double porte un seul article, une seule unité, un seul taux et un prix prédéfini pour une requête `1`, sans client et à la date configurée.

## Règle tarifaire et arrondi provisoire

On filtre par entreprise, article actif, seuil inférieur ou égal à la quantité et fenêtre avec bornes inclusives. Un client est un identifiant opaque facultatif et une règle client n’est éligible que pour une égalité exacte. Le classement est la spécificité client décroissante, la priorité de liste décroissante, le seuil décroissant, l’UUID de liste croissant, puis l’UUID de règle croissant. Sans règle, la résolution renvoie le prix standard. La devise est celle de l’article et devient non modifiable lorsqu’une règle existe. L’API n’effectue aucune conversion de devises. Les montants retournés sont **unitaires**.

Montants à deux décimales et taux à trois décimales. Le calcul PHP utilise des entiers signés de 64 bits. La taxe unitaire est le HT multiplié par le taux divisé par 100, arrondi à la demi-unité supérieure au centième. Le TTC est la somme du HT et de la taxe arrondie. Ainsi à un taux fictif de 7,125 %, `900.00` donne `64.13` de taxe et `964.13` TTC. Sans taxe attachée, le taux est zéro. Aucun taux fiscal réel n’est fourni.

Aucune convention commune d’arrondi n’a été identifiée dans le socle lu. XAF suit provisoirement la même représentation interne à deux décimales. Facturation, Ventes et Achats doivent valider ensemble la quantification finale en francs entiers XAF, le niveau d’arrondi (unité, ligne ou total), le traitement des écarts, et l’instantané des taux historiques avant usage comptable.

## API et données synthétiques

Voir [OpenAPI](docs/openapi.json). La session authentifiée du socle et l’entreprise active s’appliquent sous `/api/v1/catalog`. Envoyez `Accept: application/json` et le jeton CSRF sur les écritures. Envoyez prix, coûts, taxes et seuils sous forme de chaînes décimales, avec un point. Les réponses de listes sont paginées. Catégories et listes de prix sont consultables individuellement par identifiant, avec contrôle de l’entreprise active. Utilisez `POST /products/{id}/archive` pour archiver.

Sur une base de recette **locale et dédiée**, le seeder `Afree\Catalog\Database\Seeders\CatalogDemoSeeder` s’appelle par `app(CatalogDemoSeeder::class)->run($organizationId)` avec l’UUID de cette entreprise. Son insertion est transactionnelle et échoue proprement si les codes fictifs existent déjà. Il crée un cahier à 1 000 XAF et un palier de 900 XAF pour 10 unités en décembre 2026. Il peut être appelé via Tinker en environnement local. Pour tester au clavier, les mêmes données peuvent être créées via Paramètres puis Produits.

## Validation restante

Le Catalogue est utilisable sans Partenaires. La sélection d’un client réel pour un tarif spécial attend le service PartnerSearch de Partenaires. Les contrats sont testés, mais les parcours avec les vrais modules Stocks, Ventes et Achats restent à vérifier. Le scan par caméra ou lecteur physique reste également à tester.

# Afree-ERP · Stocks et inventaire (`afree_inventory`)

Module du groupe 4. Dépend obligatoirement de `afree_base` (`^1.0`) et `afree_catalog` (`^1.0`).

## Lot livré (`feat/m04/niveaux-entrepots`)

- Manifeste `module.json`, `composer.json` (`Afree\Inventory\`), configuration `config/inventory.php` et `InventoryServiceProvider`.
- Migrations `inventory_warehouses` et `inventory_stock_levels` (isolation `organization_id`, clé unique `(organization_id, product_id, warehouse_id)`, aucune clé étrangère vers `catalog_*`).
- Gestion des entrepôts : lieux, statut (`active` / `inactive`), entrepôt par défaut unique, priorité et règles de sélection.
- Niveaux de stock : consultation enrichie via `ProductQuery` et `UnitQuery` (SKU, nom, unité, statut archivé), quantités physique, réservée, disponible (`physique - réservée`) et attendue (`non renseignée` par défaut tant qu'aucun contrat amont `ExpectedStockProvider` n'est raccordé), seuils d'alerte et indicateur de stock bas.
- Création atomique et verrouillage déterministe `(warehouse_id, product_id)` via `StockLevelStore::lockOrCreate()`.
- Contrat public `Afree\Inventory\Contracts\Services\StockQuery` et événement `Afree\Inventory\Contracts\Events\StockLevelLow` (`ShouldDispatchAfterCommit`).
- Écoute des événements Catalogue `ProductCreated` et `ProductArchived` (conservation de l'historique).

## Permissions

Enregistrer et attribuer les droits avec :

```powershell
php artisan inventory:permissions --role=admin --grant=inventory.stock.read --grant=inventory.warehouse.manage
```

Droits déclarés dans `module.json` :
- `inventory.stock.read`
- `inventory.movement.create`
- `inventory.reservation.manage`
- `inventory.adjustment.create`
- `inventory.adjustment.validate`
- `inventory.warehouse.manage`

## Tests

```powershell
$env:APP_ENV="testing"
php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_inventory/tests
```

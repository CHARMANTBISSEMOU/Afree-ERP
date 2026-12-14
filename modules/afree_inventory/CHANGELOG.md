# Changelog · `afree_inventory`

## 1.0.0 (`feat/m04/niveaux-entrepots`)
- Initialisation de la structure du module `afree_inventory`.
- Tables `inventory_warehouses` et `inventory_stock_levels`.
- Écrans et API de consultation/gestion des entrepôts, des niveaux de stock et des seuils d'alerte.
- Contrat `StockQuery`, DTO immuables, événement `StockLevelLow` et écoute de `ProductCreated` / `ProductArchived`.

# Changelog · `afree_inventory`

## 1.1.0 (`feat/m04/reservations`)
- Ajout des réservations idempotentes, de leur libération et de la confirmation d’expédition.
- La confirmation met à jour les quantités réservée et physique et crée un mouvement dans la même transaction.
- Publication des contrats, DTO et événements publics de réservation après validation de la transaction.
- Ajout de l’écran Réservations, des routes API et des migrations associées.
- Alignement du service Mouvements sur les colonnes de la migration des niveaux de stock.

## 1.0.0 (`feat/m04/niveaux-entrepots`)
- Initialisation de la structure du module `afree_inventory`.
- Tables `inventory_warehouses` et `inventory_stock_levels`.
- Écrans et API de consultation/gestion des entrepôts, des niveaux de stock et des seuils d'alerte.
- Contrat `StockQuery`, DTO immuables, événement `StockLevelLow` et écoute de `ProductCreated` / `ProductArchived`.

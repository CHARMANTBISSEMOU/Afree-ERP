# Contrat de liaison Ventes (`afree_sales`) ↔ Stocks (`afree_inventory`) et Catalogue (`afree_catalog`)

Ce document décrit le socle de liaison utilisé par le **Groupe 5 (Ventes)** pour communiquer avec le **Groupe 4 (`afree_inventory`)** et le **Groupe 3 (`afree_catalog`)** sans dépendre directement de leurs tables SQL.

## 1. Principe d'isolation

- Ventes ne lit ni ne modifie jamais les tables `inventory_*` ou `catalog_*`.
- Tous les appels passent par le port `Afree\Sales\Contracts\Services\StockBridge`.
- Dès que `afree_inventory` (`StockReservationGateway`, `StockQuery`) et `afree_catalog` (`ProductQuery`) sont enregistrés dans le conteneur Laravel, `SalesServiceProvider` branche automatiquement `ModuleStockAdapter`.
- En environnement `local` ou `testing` sans `afree_inventory`, `SalesServiceProvider` bascule sur `SimulatedStockBridge` pour permettre les tests isolés.

## 2. Correspondance avec les contrats réels (`afree_inventory` & `afree_catalog`)

| Méthode `StockBridge` | Appels réels dans `ModuleStockAdapter` | Erreurs traduites |
| --- | --- | --- |
| `availability($orgId, $productRef)` | `ProductQuery::findActive` + `StockQuery::getAvailability` | Retourne `stockable: false` pour les services |
| `reserve($request)` | `StockQuery::resolveDefaultWarehouse` (si besoin) + `StockReservationGateway::reserve` | `InsufficientStockException`, `NonStockableItemException`, `StockBridgeException` |
| `release($orgId, $reservationRef)` | `StockReservationGateway::release` avec clé d'idempotence déterministe | `ReservationNotFoundException`, `StockBridgeException` |
| `commitDelivery($orgId, $reservationRef, null, $userId)` | `StockReservationGateway::commit` (expédition totale de la réservation) | `ReservationNotFoundException`, `StockBridgeException` |

## 3. Règles métier garanties par `SalesStockCoordinator`

1. Les articles non stockables (services dans `afree_catalog`) sont ignorés lors de la réservation.
2. Les réservations sont idempotentes par clé `(organization_id, order_ref, line_ref)`.
3. Lorsqu'une commande multi-lignes échoue en cours de réservation, les lignes déjà réservées dans le lot sont automatiquement libérées (`release`).
4. Aucune donnée de stock n'est partagée entre deux organisations différentes (`organization_id` UUID).

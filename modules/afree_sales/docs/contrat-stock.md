# Contrat de liaison Ventes (`afree_sales`) ↔ Stocks (`afree_stock`)

Ce document décrit le socle de liaison utilisé par le **Groupe 5 (Ventes)** pour communiquer avec le **Groupe 4 (Stocks)** et le **Groupe 3 (Catalogue)** sans dépendre directement de leurs tables SQL.

## 1. Principe d'isolation

- Ventes ne lit ni ne modifie jamais les tables `stock_*` ou `catalog_*`.
- Tous les appels passent par le port interne `Afree\Sales\Stock\Contracts\StockBridge`.
- En local / test (`SimulatedStockBridge`), les réservations sont simulées en mémoire avec isolation par `organization_id` (UUID).
- Dès livraison du module `afree_stock`, il suffit d'implémenter les 4 méthodes dans `ModuleStockAdapter` et de renseigner le FQCN du contrat réel dans `SalesServiceProvider`.

## 2. Opérations attendues de Stocks (`StockBridge`)

| Opération | Entrées principales | Sortie attendue | Erreurs à gérer |
| --- | --- | --- | --- |
| `availability` | `organizationId` (UUID), `productRef` | `StockAvailability` (`stockable`, `availableQty`, `reservedQty`) | Article inconnu ou organisation inactive |
| `reserve` | `StockReservationRequest` (`organizationId`, `orderRef`, `lineRef`, `productRef`, `quantity`) | `StockReservationResult` (`reservationRef`, `status`) | `InsufficientStockException`, `NonStockableItemException` |
| `release` | `organizationId`, `reservationRef`, `reason` | `void` | `ReservationNotFoundException` |
| `commitDelivery` | `organizationId`, `reservationRef`, `deliveredQty` | `void` | `ReservationNotFoundException`, quantité invalide |

## 3. Règles métier garanties par `SalesStockCoordinator`

1. Les articles non stockables (services) sont ignorés lors de la réservation.
2. Les réservations sont idempotentes par clé `(organization_id, order_ref, line_ref)`.
3. Lorsqu'une commande multi-lignes échoue en cours de réservation, les lignes déjà réservées dans le lot sont automatiquement libérées (`release`).
4. Aucune donnée de stock n'est partagée entre deux organisations différentes.

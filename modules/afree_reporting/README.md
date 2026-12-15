# Module Pilotage (afree_reporting)

## Lot B : ingestion et rejeu

| Flux | Source | Table |
|---|---|---|
| Paiements | `PaymentReceived` (Facturation) | `reporting_fact_payments` |
| Factures | `InvoiceIssued` (Facturation) | `reporting_fact_invoices` |
| Stock | `StockMovementRecorded` (Stocks) | `reporting_fact_stock_movements` |
| Commandes | `OrderValidated` (Ventes) | `reporting_fact_sales` |

Les vrais événements sont pris en compte seulement si Pilotage et le module source sont actifs.
La trace et le fait sont écrits dans la même transaction, et des index uniques empêchent les doublons.

Limites :
- `StockMovementRecorded` ne fournit pas de date : la date de réception est enregistrée.
- La reconstruction n'est pas faite : il manque un contrat public paginé listant les factures
  et les paiements d'une entreprise. Un événement manqué n'est donc pas rattrapé.

OpenAPI : le lot B n'expose aucune route HTTP, il n'ajoute donc aucune entrée.

Performance : `IngestionPerformanceTest` traite 1 000 paiements, chacun notifié deux fois
(événements fictifs, SQLite en mémoire). Il ne mesure pas PostgreSQL.

Tests : `php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_reporting/tests`

## Recette d'intégration

Le meme manifeste declare les trois droits. BCMath reste necessaire pour evaluer les seuils. Les tests de paiement utilisent un evenement fictif, ecoute uniquement en environnement de test.

Le lien Voir les alertes ouvre la liste des alertes de l’organisation active. Les essais intermodules exigent les routes de mouvements de Stocks et le contrat de paiement de Facturation. La clôture a été testée via le service existant, sans ajout de bouton.

### Raccord facultatif Facturation

Pilotage reçoit le contrat public `PaymentReceived` lorsque Facturation est
présente et que les deux modules sont actifs. Le montant payé se lit dans
`reporting_fact_payments` (une ligne par paiement) ; les montants imputés par
facture dans `reporting_fact_payment_allocations`. Ce raccord ne reçoit que
les imputations initiales de cet événement : Facturation ne publie pas encore
d’événement pour les imputations faites ultérieurement.


## Lot C : contrats publics et intégration

### Contrats KPI
- `KpiProvider` : interface publique permettant aux modules de fournir leurs indicateurs.
- `KpiDto` : structure normalisée d'un indicateur (clé, libellé, valeur, unité et description).
- `KpiReported` : événement public de remontée d'un indicateur.
- Permission dédiée : `reporting.kpi.read`.

Ce lot ne fournit pas de route HTTP KPI ni de producteur métier raccordé. Les réglages d'alertes restent documentés dans OpenAPI.

### Compatibilité
Les contrats sont regroupés dans `src/Contracts` afin de faciliter
l'intégration avec les autres modules Afree-ERP.

### Tests
Les contrats publics doivent être vérifiés par des tests dédiés
afin de garantir leur stabilité et leur compatibilité.

Le vrai tableau de bord lit les mêmes rapports que l’écran et les exports. Il expose les sources indisponibles comme telles, sans les remplacer par zéro. Les alertes de stock correspondent aux alertes actives maintenant ; les autres cartes appliquent les filtres de période, fuseau et devise. Accès : reporting.dashboard.read pour l’écran et reporting.kpi.read pour les données JSON.

# Module Pilotage (afree_reporting)

## Lot B : ingestion et rejeu
Fait : paiements, commandes, factures, mouvements de stock (fait + trace dans une même transaction,
sans doublon), avec des événements fictifs.
À faire : vrais événements, reconstruction, test de performance, OpenAPI.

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

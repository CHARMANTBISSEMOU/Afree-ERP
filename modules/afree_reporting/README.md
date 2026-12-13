# Module Pilotage (afree_reporting)

## Lot B : ingestion et rejeu
Fait : paiements (fait + trace dans une même transaction, sans doublon), avec un événement fictif.
À faire : commandes, factures, mouvements de stock, reconstruction, test de performance, OpenAPI.

Tests : `php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_reporting/tests`

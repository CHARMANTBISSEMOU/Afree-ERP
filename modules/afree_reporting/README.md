# Module Pilotage (afree_reporting)

## Lot B : ingestion et rejeu
Fait : paiements (fait + trace dans une même transaction, sans doublon), avec un événement fictif.
À faire : commandes, factures, mouvements de stock, reconstruction, test de performance, OpenAPI.

Tests : `php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_reporting/tests`

## Recette d'intégration

Le meme manifeste declare les trois droits. BCMath reste necessaire pour evaluer les seuils. Les tests de paiement utilisent un evenement fictif, ecoute uniquement en environnement de test.

Ce lot ne raccorde ni un paiement reel de Facturation, ni un mouvement reel de Stocks. Il ne remplace pas l'apercu Pilotage du socle. Avant validation de bout en bout, brancher les vrais contrats, ouvrir l'ecran depuis le menu et tester une nouvelle baisse de stock ainsi qu'un vrai paiement rejoue.

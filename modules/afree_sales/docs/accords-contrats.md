# Accords de contrats (suivi du Membre 5)

| Contrat | Propriétaire | Statut | Débloque |
|---|---|---|---|
| CustomerQuery, PartnerSearch | Groupe 2 | Publié (v0, non gelé) | Membre 1 |
| ProductQuery, PriceResolver, TaxRateQuery, UnitQuery | Groupe 3 | Publié dans main | Membre 1 |
| StockReservationGateway | Groupe 4 | À envoyer (notre proposition) | Membres 3 et 4 |
| Droits, dépendance Stock, menu | Groupe 1 | À envoyer | Tous |
| Facturation, livraison partielle | Groupe 8 | À envoyer | Membre 4 |
| OpportunityOutcomeRecorder (facultatif) | Groupe 7 | Publié, ne pas brancher sans accord | Membre 1 |
| QuoteQuery, OrderQuery, événements | Équipe Ventes | À relire | Membres 1 à 4 |

## Messages à envoyer

**Groupe 4** : « Voici notre proposition (`src/Application/Ports/StockReservationGateway.php`). Merci de confirmer méthodes, champs, erreurs, origine de l'entrepôt, et l'identifiant du module (`afree_stock` ou `afree_inventory`). »

**Groupe 3** : « Ventes doit-il arrondir les totaux XAF en francs entiers, à la ligne ou au total ? »

**Groupe 1** : « Merci de confirmer les droits pour accepter, refuser, convertir, modifier une commande et lire les bons (`config/sales.php`), et d'ajouter Commandes et Livraisons au menu latéral. »

**Groupe 8** : « Facture-t-on chaque livraison partielle, ou la commande entièrement livrée ? »

# Alertes de Pilotage

Le lien Voir les alertes du socle montre les alertes enregistrées pour l’organisation active. Pilotage doit être activé (clé du catalogue : afree_reports) ; l’accès exige le droit de lecture du module et reporting.alert.read.

Le raccord utilise l’événement public StockLevelLow, émis par Stocks après validation de sa transaction. Pilotage n'accède pas aux tables de Stocks ; le nom du produit vient du contrat du Catalogue. Une seule alerte active est permise par organisation, produit et entrepôt. La règle Pilotage doit être active ; la quantité doit être strictement en dessous du plus bas des deux seuils (Stocks et Pilotage).

Stocks émet actuellement cet événement lors du réglage du seuil, pas à chaque mouvement ni lors du retour à la normale. Le raccord ne clôture aucune alerte automatiquement. Une alerte clôturée par le cas d’usage existant ne bloque pas une nouvelle occurrence.

Le flux Facturation reste à raccorder. Aucun événement fictif de Facturation n’est émis en production. Aucun envoi de courriel ou de notification n’est implémenté.

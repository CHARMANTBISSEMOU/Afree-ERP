# Facturation

Le module consomme les contrats publics de Ventes et Partenaires. Une facture est créée uniquement pour une commande entièrement livrée, une seule fois par organisation et commande. Les lignes, montants, coordonnées et l'adresse de facturation sont copiés sur la facture pour préserver l'historique.

Après création, Facturation renvoie `BillingStatus::Invoiced` à Ventes via `OrderStatusUpdater` et publie `InvoiceIssued` après le commit. `InvoiceIssuer` et `InvoiceQuery` sont les interfaces publiques ; les événements sont dans `src/Contracts/Events`. Ventes doit fournir une implémentation de `OrderQuery` et `OrderStatusUpdater` pour activer le flux réel ; ces commandes et écrans ne sont pas encore implémentés dans le dépôt.

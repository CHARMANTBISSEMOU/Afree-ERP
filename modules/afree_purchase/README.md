# Module Achats (`afree_purchase`)

Module 6 d'Afree-ERP : commandes fournisseurs, approbation par seuils, et réceptions partielles ou complètes transmises au module Stock via le port `StockReceiver`.

## Parcours disponibles

- **Commandes fournisseurs** : liste filtrable par fournisseur, état et dates, création d'un brouillon à partir des fournisseurs actifs de Partenaires et des articles actifs du Catalogue, puis consultation du détail et de l'historique.
- **Approbations** : file des commandes en attente. L'auteur ne peut pas approuver sa commande; les approbateurs requis sont distincts. Un montant égal au seuil minimum correspond à la règle.
- **Réceptions** : file des commandes ouvertes ou partiellement reçues. Les quantités dépassant le reste sont refusées. L'enregistrement d'une réception et son mouvement de stock sont exécutés dans la même transaction; la clé d'idempotence protège les rejouements.
- **Règles d'approbation** : création, activation et désactivation de seuils par organisation.

Les informations fournisseur et article sont obtenues par les contrats publics de Partenaires et Catalogue. Achats ne copie pas leurs référentiels et ne crée pas de clés étrangères vers leurs tables. Le rattachement au stock utilise le contrat public de Stock lorsqu'il est actif. Aucun flux vers Ventes ni facture fournisseur n'est créé par ce module.

Les contrats `PurchaseOrderQuery` et `PurchaseOrderStatusUpdater` fournissent une lecture DTO et les transitions contrôlées (soumettre, approuver, annuler), sans setter d'état générique. Les événements publics `PurchaseOrderCreated`, `PurchaseOrderApproved`, `GoodsReceived` et `PurchaseOrderCancelled` sont envoyés après validation de la transaction. Les options de réapprovisionnement automatique et de demandes de prix restent hors de ce parcours de livraison.

## Permissions déclarées

- `purchase.order.read`
- `purchase.order.create`
- `purchase.order.submit`
- `purchase.order.approve`
- `purchase.order.cancel`
- `purchase.receipt.create`
- `purchase.approval.manage`

## Vérification

Les tests du module se trouvent dans `tests/Feature`, `tests/Unit` et `tests/Contract`. La couverture d'intégration Stock vérifie une réception partielle de 4 unités sur 10, le rejeu idempotent, puis la réception des 6 unités restantes et la clôture de la commande. Pour vérifier l'intégration réelle, exécuter les tests du module sur SQLite et PostgreSQL avec les modules Partenaires, Catalogue et Stock activés; le test PostgreSQL de l'intégration est bloquant avant approbation de la PR.

L'API est décrite dans [`docs/openapi.yaml`](docs/openapi.yaml). Les pages web sont exposées sous `/espace/afree_purchase`.

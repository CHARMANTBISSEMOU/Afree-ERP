# Module Achats (`afree_purchase`)

Module 6 d'Afree-ERP : commandes fournisseurs, approbation par seuils, et réceptions partielles ou complètes transmises au module Stock via le port `StockReceiver`.

## Parcours disponibles

- **Commandes fournisseurs** : liste filtrable par fournisseur, état et dates, création d'un brouillon à partir des fournisseurs actifs de Partenaires et des articles actifs du Catalogue, puis consultation du détail et de l'historique. Le bouton **Créer un article** ouvre la saisie Catalogue dans le formulaire, sans enregistrer ni effacer la commande. Il faut les droits Catalogue nécessaires et une unité déjà configurée.
- **Approbations** : file des commandes en attente. L'auteur ne peut pas approuver sa commande; les approbateurs requis sont distincts. Un montant égal au seuil minimum correspond à la règle.
- **Réceptions** : file des commandes ouvertes ou partiellement reçues. Les quantités dépassant le reste sont refusées. L'enregistrement d'une réception et son mouvement de stock sont exécutés dans la même transaction; la clé d'idempotence protège les rejouements. Après validation à l'écran, la fiche de commande détaille chaque réception et son lien vers le mouvement exact, si l'utilisateur a accès aux Stocks.
- **Règles d'approbation** : création, activation et désactivation de seuils par organisation.

Les informations fournisseur et article sont obtenues par les contrats publics de Partenaires et Catalogue. Achats ne copie pas leurs référentiels et ne crée pas de clés étrangères vers leurs tables. Le rattachement au stock utilise le contrat public de Stock lorsqu'il est actif. Aucun flux vers Ventes ni facture fournisseur n'est créé par ce module.

Les contrats `PurchaseOrderQuery` et `PurchaseOrderStatusUpdater` fournissent une lecture DTO et les transitions contrôlées (soumettre, approuver, annuler). Les événements publics `PurchaseOrderCreated`, `PurchaseOrderApproved`, `GoodsReceived` et `PurchaseOrderCancelled` sont envoyés après validation de la transaction.

## Réapprovisionnement

Le menu **Achats → Réapprovisionnement** et `GET /api/v1/purchase/reorder-suggestions` requièrent `purchase.order.read`. Le filtre `warehouse_id` accepte un entrepôt actif de l’organisation courante. Achats mémorise les couples article-entrepôt des événements `StockLevelLow` reçus depuis l’installation de la migration, puis relit les niveaux courants via `StockQuery`. Pour un article actif, la quantité proposée est le seuil moins le disponible après réservations, dans l’unité Catalogue et seulement si l’écart est strictement positif. Exemple : un seuil de 10 avec 4 unités disponibles propose 6 unités. Le stock attendu ne réduit pas cet écart. Une ancienne alerte soulagée disparaît de la liste. Les alertes antérieures à la migration apparaissent après une nouvelle émission de Stocks, par exemple lors du réenregistrement du seuil via Stocks.

Stocks inactif ou absent renvoie `503 purchase.stock_unavailable`. Une réponse `200` avec une liste vide signifie qu’aucune alerte connue ne présente d’écart positif. La consultation ne crée aucune commande.

## Demandes de prix

Le menu **Achats → Demandes de prix** et les lectures de `/api/v1/purchase/quote-requests` requièrent `purchase.order.read`. Créer une demande, saisir une réponse et convertir une proposition requièrent aussi `purchase.order.create`. Les sélecteurs utilisent les fournisseurs actifs de Partenaires et les articles stockables actifs du Catalogue. Les quantités sont saisies dans l’unité Catalogue. Préparez la demande, transmettez-la par votre canal habituel puis saisissez chaque réponse avec les prix unitaires HT, la taxe et, le cas échéant, la référence fournisseur. Toutes les réponses d’une demande utilisent la même devise. Un fournisseur sans réponse enregistrée reste en attente.

Le bouton **Retenir et créer une commande brouillon** reprend les quantités demandées et les prix du fournisseur retenu. La commande passe ensuite par la soumission et les règles d’approbation habituelles. Répéter la conversion du même fournisseur renvoie le brouillon déjà créé. Une sélection différente après conversion reçoit un conflit. Les réponses deviennent alors consultables en lecture seule.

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

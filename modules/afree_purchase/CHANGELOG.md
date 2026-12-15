# Changelog — free_purchase

## [Unreleased — Draft PR vers main]

### Ajouté
* Manifeste module.json, PurchaseServiceProvider, configuration config/purchase.php et migrations préfixées purchase_.
* Contrats (SupplierQuery, ProductQuery, StockReceiver), DTO et implémentations en mémoire (FakeSupplierQuery, FakeProductQuery, FakeStockReceiver).
* Énumérations PurchaseOrderStatus et ReceiptStatus, calcul décimal exact sans loat (DecimalMath, PurchaseOrderTotalsCalculator) et conservation du prix unitaire négocié.
* Règles d'approbation (ApprovalRule), contrôle des permissions purchase.*, blocage de l'auto-approbation, gestion du fournisseur archivé et PurchaseOrderWorkflowService.
* Service de réception PurchaseReceiptService avec calcul du reliquat, clôture automatique à reste nul, refus de dépassement, clé d'idempotence et hook de rollback.
* Orchestrateur PurchaseOrderUseCase, validateur PurchaseInputValidator, dépôt PurchaseOrderRepository et écrivain transactionnel PurchaseOrderWriter scopés par organization_id.
* Formateur PurchaseViewFormatter et vues Blade (orders/index, orders/create, eceipts/create, pprovals/rules).
* Script autonome de vérification 	ests/verify_domain.php.

### En attente avant sortie du statut Draft
* Validation de bout en bout de la réception réelle avec l'implémentation StockReceiver de free_inventory.
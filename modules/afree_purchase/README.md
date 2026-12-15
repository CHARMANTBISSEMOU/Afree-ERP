# Module free_purchase — Achats et approvisionnements

Module métier isolé sous modules/afree_purchase/ pour le projet **Afree-ERP** (Groupe 6). Tous les fichiers PHP et Markdown sont maintenus en **UTF-8 sans BOM** et vérifiés sous PHP 8.2.12 (php -l).

## 1. Architecture et isolation des couches

* **Manifeste et fournisseur de services :** module.json, config/purchase.php, src/PurchaseServiceProvider.php et migrations SQL préfixées purchase_.
* **Contrats et DTO (src/Contracts/) :** SupplierQuery, ProductQuery, StockReceiver ainsi que SupplierRecord, ProductRecord, StockReceiptItemInput et StockReceiptResult.
* **Fakes en mémoire (src/Infrastructure/Fakes/) :** FakeSupplierQuery, FakeProductQuery et FakeStockReceiver pour tester la logique sans dépendance externe.
* **Domaine (src/Domain/) :**
  * Énumérations : PurchaseOrderStatus (draft, submitted, pproved, open, partially_received, eceived, closed, cancelled) et ReceiptStatus (draft, alidated, cancelled).
  * Calcul exact sans loat : DecimalMath (arithmétique entière mise à l'échelle : échelle 6 pour les quantités, échelle 2 par défaut pour les montants) et PurchaseOrderTotalsCalculator.
  * Workflow et approbations : ApprovalRule (purchase_approval_rules) et PurchaseOrderWorkflowService.
  * Réceptions : PurchaseReceiptService (réception partielle ou complète, reliquat, clôture automatique à reste nul, refus de dépassement, clé d'idempotence et hook de rollback).
* **Application (src/Application/) :** PurchaseOrderUseCase et PurchaseInputValidator.
* **Persistance scopée (src/Infrastructure/Persistence/) :** PurchaseOrderRepository et PurchaseOrderWriter.
* **Présentation (src/Presentation/ et esources/views/) :** PurchaseViewFormatter et vues Blade pour les commandes, les réceptions et les règles d'approbation.
* **Banc de vérification CLI (	ests/verify_domain.php) :** script autonome exécutable en ligne de commande (php modules/afree_purchase/tests/verify_domain.php).

## 2. Règles métier et invariants

* **Périmètre organisationnel (organization_id) :** exigé et dérivé côté serveur sur chaque opération de lecture, d'écriture, de validation ou de réception.
* **Isolation stricte des données :** préfixe de tables purchase_, aucune jointure SQL ni clé étrangère inter-modules.
* **Zéro loat financier :** tous les montants, quantités, reliquats et totaux sont manipulés via DecimalMath sans virgule flottante binaire.
* **Prix d'achat négocié :** 
egotiated_unit_price est conservé tel qu'établi sur la ligne de commande et jamais écrasé par un prix catalogue ou un prix de vente.
* **Fournisseur archivé :** interdit lors de la création d'une nouvelle commande (esolveSupplierForNewOrder), mais consultable en lecture seule sur une commande existante (esolveSupplierForExistingOrder).
* **Séparation des tâches (non-auto-approbation) :** le créateur d'une commande (creatorUserId) ne peut pas approuver sa propre commande (ctorUserId === creatorUserId).
* **Réceptions, idempotence et rollback :** contrôle strict du reliquat restant, clôture automatique lorsque le reste atteint zéro, rejeu sûr via clé d'idempotence et exécution du rollback si StockReceiver rejette un mouvement.

## 3. Permissions purchase.*

* purchase.order.read : consultation des commandes et informations fournisseurs associées.
* purchase.order.create : préparation/création de commande brouillon avec un fournisseur actif.
* purchase.order.submit : soumission d'une commande en brouillon.
* purchase.order.approve : approbation d'une commande soumise par un approbateur distinct du créateur.
* purchase.order.cancel : annulation d'une commande selon les transitions autorisées.
* purchase.receipt.create : enregistrement des réceptions partielles ou complètes et déclenchement de l'entrée en stock.
* purchase.approval.manage : gestion des règles d'approbation par seuil.

## 4. État de la Pull Request (Draft vers main)

La Pull Request vers main est maintenue en **Draft** (brouillon) tant que l'intégration réelle de StockReceiver avec free_inventory n'a pas été testée et validée sur l'environnement cible (rejeu idempotent réel, refus/rollback en cas d'erreur stock, reliquat et clôture automatique, ainsi que la réversibilité des migrations).
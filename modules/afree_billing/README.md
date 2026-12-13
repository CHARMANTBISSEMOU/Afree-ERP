# Afree-ERP — Module Facturation (`afree_billing` · Lot Paiements & Impayés)

Ce module implémente le lot **Paiements clients et suivi des impayés** du groupe 8 (`feat/m08/paiements`), dans le périmètre strict du dossier `modules/afree_billing/` :

1. **Tables et écrans des paiements** : `billing_invoices` (socle compatible `Schema::hasTable`), `billing_payment_methods`, `billing_payments`, `billing_payment_allocations`, `billing_overdue_notifications`, et les écrans `/espace/afree_billing/paiements`, `/espace/afree_billing/paiements/nouveau`, `/espace/afree_billing/paiements/{id}` et `/espace/afree_billing/impayes`.
2. **Paiement partiel et solde** : enregistrement manuel (`cash`, `bank_transfer`, `check`, `mobile_money`), paiement partiel mettant à jour `paid_amount`, `balance_amount` et le statut (`partially_paid` → `paid`), répartition multi-factures du même client et de la même devise, et imputation ultérieure du reste à affecter.
3. **Blocage des dépassements et doublons** : verrous transactionnels (`lockForUpdate()`), blocage de tout dépassement de solde facture ou de montant paiement, blocage des factures non payables (`draft`, `cancelled`, `paid`), vérification client/devise, et idempotence stricte via `(organization_id, idempotency_key)`.
4. **Interfaces et événements des paiements et impayés** : contrats publics `PaymentQuery` et `ReceivablesQuery` (+ faux `InMemory*`), et événements après commit `PaymentReceived`, `InvoicePaid` et `InvoiceOverdue` (dédupliqués).

> **Note de raccordement (`afree_sales`)** : dans `module.json`, `afree_sales` est placé dans `dependencies.optional` tant que le groupe 5 n'a pas fusionné `modules/afree_sales/` sur `main`, afin que le chargeur `ManifestRegistry` ne bloque pas le démarrage du socle. Il passera dans `dependencies.required` lors de l'intégration finale du module Facturation.

## Commandes utiles

```powershell
php artisan migrate
php artisan billing:permissions --role=admin
php artisan billing:detect-overdue
```

## Tests

```powershell
$env:APP_ENV='testing'; $env:APP_LOCALE='fr'; php vendor/bin/phpunit --bootstrap tests/bootstrap-modules.php modules/afree_billing/tests
```

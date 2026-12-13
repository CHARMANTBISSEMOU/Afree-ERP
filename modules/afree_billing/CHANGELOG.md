# Journal des modifications — `afree_billing`

## [0.1.0] - 2026-12-13
### Ajouté (Lot Mbunam — `feat/m08/paiements`)
- Migrations réversibles `billing_invoices` (protégée `Schema::hasTable`), `billing_payment_methods`, `billing_payments`, `billing_payment_allocations` et `billing_overdue_notifications`.
- Domaine monétaire exact en entiers mineurs (`Money`), statuts de facture et codes de moyens de paiement manuels (`cash`, `bank_transfer`, `check`, `mobile_money`).
- Cas d'usage transactionnels `RecordPayment`, `AllocatePayment` et `DetectOverdueInvoicesService` avec verrous `FOR UPDATE`, blocage des dépassements et idempotence anti-doublon.
- Contrats publics `PaymentQuery`, `ReceivablesQuery`, DTOs immuables, exceptions typées, événements `PaymentReceived`, `InvoicePaid`, `InvoiceOverdue` (`ShouldDispatchAfterCommit`) et faux `InMemory*`.
- Écrans Blade `/espace/afree_billing/paiements`, `/nouveau`, `/{id}` et `/impayes`, ainsi que l'API REST `/api/v1/billing/payments*` et `/receivables*` documentée dans `docs/openapi.yaml`.
- Suite de tests Unit, Feature, Integration et Contract.

# Contrats publics du module Facturation (`afree_billing` — lot Paiements & Impayés)

Les autres modules utilisent exclusivement `Afree\Billing\Contracts`. Ils ne lisent jamais les tables `billing_*` directement.

## Services exposés (`Afree\Billing\Contracts\Services`)

| Interface | Méthodes | Usage principal |
|---|---|---|
| `PaymentQuery` | `findById`, `findByIdempotencyKey`, `listForInvoice`, `listForCustomer`, `totalPaidForInvoice` | Consultation des paiements et imputations |
| `ReceivablesQuery` | `listOpenReceivables`, `listOverdue`, `customerTotals`, `organizationOutstandingTotal` | Suivi des impayés, soldes et retards |

### Règles des services

1. Chaque méthode prend `string $organizationId` en premier argument. Un enregistrement d'une autre organisation est invisible (`null` / liste vide).
2. Tous les montants sont en **unités mineures exactes** (`int`), jamais en `float` (`XAF`/`XOF` précision 0 : `20000` = `20 000 FCFA` ; `EUR`/`USD` précision 2 : `12550` = `125,50 €`).
3. Les DTOs renvoyés (`PaymentSummary`, `PaymentAllocationSummary`, `ReceivableSummary`, `CustomerReceivablesTotals`) sont immuables (`final readonly`).
4. Pour les tests isolés des autres modules, `Afree\Billing\Testing` expose `InMemoryBillingStore`, `InMemoryPaymentQuery` et `InMemoryReceivablesQuery`.

## Événements publiés (`Afree\Billing\Contracts\Events`)

Tous les événements héritent de `BillingEvent` et implémentent `ShouldDispatchAfterCommit`. Ils portent les champs communs `eventId` (UUIDv7), `event`, `version` (`1`), `occurredAt` (UTC ISO-8601), `organizationId` et `correlationId`.

| Nom | Classe | Champs principaux |
|---|---|---|
| `billing.payment.received` | `PaymentReceived` | `paymentId`, `customerId`, `amount` (int), `allocatedAmount`, `unallocatedAmount`, `currency`, `methodCode`, `paymentDate`, `reference`, `idempotencyKey`, `allocations` |
| `billing.invoice.paid` | `InvoicePaid` | `invoiceId`, `invoiceNumber`, `customerId`, `totalAmount`, `paidAmount`, `currency`, `paymentId`, `paidAt` |
| `billing.invoice.overdue` | `InvoiceOverdue` | `invoiceId`, `invoiceNumber`, `customerId`, `customerName`, `dueDate`, `balanceAmount` (int), `balance` (chaîne décimale exacte), `currency`, `daysOverdue` |

### Compatibilité Pilotage (`afree_reporting`)

- `PaymentReceived` expose `eventId`, `organizationId`, `paymentId`, `amount` (int unités mineures), `currency` et `occurredAt` (UTC) en propriétés publiques `readonly`.
- `InvoiceOverdue` expose `organizationId`, `invoiceId`, `invoiceNumber`, `dueDate`, `balanceAmount` (int) et `balance` (chaîne décimale exacte pour `OverdueInvoiceRule`).
- `billing_overdue_notifications` garantit qu'un rejeu de détection ne publie pas deux fois `InvoiceOverdue` pour la même facture.

## Idempotence et blocage des dépassements

- `RecordPayment` utilise la clé `(organization_id, idempotency_key)` sous verrou transactionnel + contrainte unique SQL : un rejeu renvoie le paiement déjà enregistré sans double imputation ni second événement.
- `RecordPayment` et `AllocatePayment` verrouillent les lignes `billing_invoices` et `billing_payments` (`FOR UPDATE`), interdisent tout dépassement du solde dû ou du montant disponible, ainsi que les factures `draft`/`cancelled`/`paid`, les écarts de client ou de devise.

# Contrats publics du module Facturation (`afree_billing` — lot Paiements & Impayés, Mbunan)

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
4. Les soldes des factures (`paidAmount`, `balanceAmount`) sont calculés à partir des imputations de paiement, des avoirs émis et du total TTC de la facture.

## Événements publiés (`Afree\Billing\Contracts\Events`)

Tous les événements héritent de `BillingEvent` et implémentent `ShouldDispatchAfterCommit`.

| Nom | Classe | Champs principaux |
|---|---|---|
| `billing.payment.received` | `PaymentReceived` | `paymentId`, `customerId`, `amount` (int), `allocatedAmount`, `unallocatedAmount`, `currency`, `methodCode`, `paymentDate`, `reference`, `idempotencyKey`, `allocations` |
| `billing.invoice.paid` | `InvoicePaid` | `invoiceId`, `invoiceNumber`, `customerId`, `totalAmount`, `paidAmount`, `currency`, `paymentId`, `paidAt` |
| `billing.invoice.overdue` | `InvoiceOverdue` | `invoiceId`, `invoiceNumber`, `customerId`, `customerName`, `dueDate`, `balanceAmount` (int), `balance` (chaîne décimale exacte), `currency`, `daysOverdue` |
| `billing.credit_note.issued` | `CreditNoteIssued` | `creditNoteId`, `creditNoteNumber`, `invoiceId`, `amount` (int), `currency` |

## Idempotence et blocage des dépassements

- `RecordPayment` utilise la clé `(organization_id, idempotency_key)` sous verrou transactionnel + contrainte unique SQL : un rejeu renvoie le paiement déjà enregistré sans double imputation ni second événement.
- `RecordPayment` et `AllocatePayment` verrouillent les lignes `billing_invoices` et `billing_payments` (`FOR UPDATE`), interdisent tout dépassement du solde dû ou du montant disponible, ainsi que les factures `draft`/`cancelled`/`paid`, les écarts de client ou de devise.

## Avoirs

`POST /api/v1/billing/invoices/{invoice}/credit-notes` émet un avoir immuable. Il exige `billing.creditnote.create`, un motif et une clé d’idempotence. Les montants sont des unités mineures entières dans la devise de la facture. Les avoirs cumulés ne dépassent jamais le total TTC d’origine; leur impact est soustrait du solde avant toute nouvelle imputation de paiement. L’événement `billing.credit_note.issued` est diffusé après commit.

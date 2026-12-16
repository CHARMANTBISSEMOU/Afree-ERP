<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Invoice;

use Afree\Billing\Contracts\Events\InvoiceIssued;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Domain\Payment\InvoiceStatus;
use Afree\Billing\Domain\WalkInCustomer;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Afree\Partners\Contracts\Dto\AddressSummary;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\CustomerQuery;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Émet une facture brouillon : contrôle, instantané client, numéro définitif, verrouillage.
 *
 * - Seule une facture « brouillon » avec au moins une ligne et un total cohérent est émise.
 * - Rejouer l'émission d'une facture déjà émise renvoie la même facture (même numéro),
 *   sans nouveau numéro et sans nouvel événement.
 * - Une facture d'une autre entreprise est introuvable (isolation).
 */
final class IssueInvoice
{
    public function __construct(
        private readonly CustomerQuery $customers,
        private readonly InvoiceNumberGenerator $numbers,
    ) {}

    /** @return array{invoice: BillingInvoice, replayed: bool} */
    public function handle(
        string $organizationId,
        string $invoiceId,
        ?int $actorUserId = null,
        ?string $correlationId = null,
    ): array {
        $corrId = $correlationId !== null && trim($correlationId) !== '' ? trim($correlationId) : (string) Str::uuid7();

        return DB::transaction(function () use ($organizationId, $invoiceId, $actorUserId, $corrId): array {
            /** @var BillingInvoice|null $invoice */
            $invoice = BillingInvoice::query()
                ->where('organization_id', $organizationId)
                ->where('id', $invoiceId)
                ->lockForUpdate()
                ->first();

            if ($invoice === null) {
                throw BillingException::invoiceNotFound($invoiceId);
            }

            $status = $invoice->statusEnum();

            // Rejeu : déjà émise (ou payée) avec un numéro -> on renvoie l'existant.
            if ($status !== InvoiceStatus::Draft && $status !== InvoiceStatus::Cancelled && $invoice->number !== null) {
                return ['invoice' => $invoice, 'replayed' => true];
            }

            if ($status !== InvoiceStatus::Draft) {
                throw BillingException::invoiceNotIssuable(
                    $invoice->id,
                    $status->value,
                    'Seule une facture brouillon peut être émise (état actuel : '.$status->label().').',
                );
            }

            $this->assertConsistent($invoice);

            // Le document garde les identités du client et de l’émetteur à l’émission.
            $walkIn = $invoice->isWalkIn();
            $customer = null;
            if (! $walkIn) {
                try {
                    $customer = $this->customers->requireActive($organizationId, $invoice->customer_id);
                } catch (PartnerNotFound|PartnerArchived) {
                    throw BillingException::invalid('Le client de cette facture est introuvable ou archivé.');
                }
            }

            $issueDate = $invoice->issue_date !== null ? Carbon::parse($invoice->issue_date) : now();
            $dueDate = $walkIn ? $issueDate->copy() : (
                $invoice->due_date !== null
                    ? Carbon::parse($invoice->due_date)
                    : $issueDate->copy()->addDays((int) config('billing.default_due_days', 30))
            );
            if ($dueDate->lt($issueDate->copy()->startOfDay())) {
                throw BillingException::invalid('L’échéance ne peut pas précéder la date de la facture.');
            }

            $issuer = $this->issuerSnapshot($organizationId);
            $invoice->forceFill([
                'number' => $this->numbers->next($organizationId, (int) $issueDate->format('Y')),
                'status' => InvoiceStatus::Issued->value,
                'customer_name' => $customer?->name ?? WalkInCustomer::NAME,
                'customer_tax_id' => $customer?->taxId,
                'customer_address' => $this->formatAddress($customer?->billingAddress),
                'issuer_snapshot' => $issuer,
                'issue_date' => $issueDate->toDateString(),
                'due_date' => $dueDate->toDateString(),
                'issued_at' => now(),
                'issued_by' => $actorUserId,
            ])->save();

            event(new InvoiceIssued(
                organizationId: $organizationId,
                correlationId: $corrId,
                invoiceId: $invoice->id,
                invoiceNumber: (string) $invoice->number,
                customerId: $invoice->customer_id,
                orderId: $invoice->order_id,
                totalAmount: (int) $invoice->total_amount,
                currency: $invoice->currency,
                issueDate: $issueDate->toDateString(),
                dueDate: $dueDate->toDateString(),
            ));

            return ['invoice' => $invoice, 'replayed' => false];
        });
    }

    private function assertConsistent(BillingInvoice $invoice): void
    {
        $lines = DB::table('billing_invoice_lines')->where('invoice_id', $invoice->id);

        if ((clone $lines)->count() === 0) {
            throw BillingException::invalid('Impossible d’émettre une facture sans ligne.');
        }
        if ((int) $invoice->total_amount <= 0) {
            throw BillingException::invalid('Le total de la facture doit être strictement positif.');
        }
        if ((int) $invoice->total_amount !== (int) $invoice->subtotal_amount + (int) $invoice->tax_amount) {
            throw BillingException::invalid('Le total doit être égal au sous-total plus les taxes.');
        }
        $lineTotals = (clone $lines)
            ->selectRaw('COALESCE(SUM(total_amount), 0) as total_amount, COALESCE(SUM(tax_amount), 0) as tax_amount, COALESCE(SUM(total_amount - tax_amount), 0) as subtotal_amount')
            ->first();
        if ((int) $lineTotals->tax_amount !== (int) $invoice->tax_amount
            || (int) $lineTotals->subtotal_amount !== (int) $invoice->subtotal_amount
            || (int) $lineTotals->total_amount !== (int) $invoice->total_amount) {
            throw BillingException::invalid('Les montants de l’en-tête ne correspondent pas au total des lignes.');
        }
    }

    /** @return array{legal_name: string, address: ?string, tax_id: ?string, email: ?string, phone: ?string} */
    private function issuerSnapshot(string $organizationId): array
    {
        if (! app()->bound(OrganizationProfileQuery::class)) {
            throw BillingException::invalid('Le profil officiel de l’entreprise est indisponible. Réessayez lorsque le module Organisation sera disponible.');
        }

        $profile = app(OrganizationProfileQuery::class)->findByOrganization($organizationId);
        if ($profile === null || $profile->organizationId !== $organizationId || trim($profile->legalName) === '') {
            throw BillingException::invalid('Renseignez le nom officiel de l’entreprise dans la fiche Organisation avant d’émettre cette facture.');
        }

        $address = trim((string) $profile->address);
        if ($address === '') {
            $address = implode(', ', array_filter([$profile->city, $profile->country]));
        }

        return [
            'legal_name' => $profile->legalName,
            'address' => $address === '' ? null : $address,
            'tax_id' => $profile->taxId,
            'email' => $profile->email,
            'phone' => $profile->phone,
        ];
    }

    private function formatAddress(?AddressSummary $a): ?string
    {
        if ($a === null) {
            return null;
        }

        $parts = array_filter([$a->line1, $a->line2, $a->postalCode, $a->city, $a->region, $a->country], static fn (?string $p): bool => $p !== null && trim($p) !== '');

        return implode(', ', $parts) ?: null;
    }
}

<?php

declare(strict_types=1);

namespace Afree\Billing\Infrastructure\Models;

use Afree\Billing\Domain\Payment\InvoiceStatus;
use Afree\Billing\Domain\WalkInCustomer;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class BillingInvoice extends Model
{
    use HasUuids;

    protected $table = 'billing_invoices';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'subtotal_amount' => 'integer',
            'tax_amount' => 'integer',
            'total_amount' => 'integer',
            'issuer_snapshot' => 'array',
            'issue_date' => 'date:Y-m-d',
            'due_date' => 'date:Y-m-d',
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BillingPaymentAllocation::class, 'invoice_id');
    }

    public function creditNotes(): HasMany
    {
        return $this->hasMany(BillingCreditNote::class, 'invoice_id');
    }

    public function statusEnum(): InvoiceStatus
    {
        return InvoiceStatus::from($this->status);
    }

    public function isWalkIn(): bool
    {
        return WalkInCustomer::isInvoice((string) $this->id, (string) $this->customer_id, (string) $this->source, $this->order_id);
    }

    public function computedPaidAmount(): int
    {
        if (array_key_exists('allocations_sum_amount', $this->attributes)) {
            return (int) ($this->attributes['allocations_sum_amount'] ?? 0);
        }

        return (int) $this->allocations()->sum('amount');
    }

    public function computedBalanceAmount(): int
    {
        return max(0, (int) $this->total_amount - $this->computedPaidAmount() - $this->computedCreditedAmount());
    }

    public function computedCreditedAmount(): int
    {
        if (array_key_exists('credit_notes_sum_amount', $this->attributes)) {
            return (int) ($this->attributes['credit_notes_sum_amount'] ?? 0);
        }

        return (int) $this->creditNotes()->where('status', 'issued')->sum('amount');
    }
}

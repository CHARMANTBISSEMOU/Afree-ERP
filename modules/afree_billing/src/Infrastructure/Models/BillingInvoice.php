<?php

declare(strict_types=1);

namespace Afree\Billing\Infrastructure\Models;

use Afree\Billing\Domain\Payment\InvoiceStatus;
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
            'paid_amount' => 'integer',
            'credit_note_amount' => 'integer',
            'balance_amount' => 'integer',
            'issued_at' => 'datetime',
            'due_date' => 'date:Y-m-d',
            'paid_at' => 'datetime',
        ];
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BillingPaymentAllocation::class, 'invoice_id');
    }

    public function statusEnum(): InvoiceStatus
    {
        return InvoiceStatus::from($this->status);
    }
}

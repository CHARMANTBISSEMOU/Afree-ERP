<?php

declare(strict_types=1);

namespace Afree\Billing\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class BillingPayment extends Model
{
    use HasUuids;

    protected $table = 'billing_payments';

    public $incrementing = false;

    protected $keyType = 'string';

    /** @var list<string> */
    protected $guarded = [];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'payment_date' => 'date:Y-m-d',
            'amount' => 'integer',
            'allocated_amount' => 'integer',
            'unallocated_amount' => 'integer',
        ];
    }

    public function method(): BelongsTo
    {
        return $this->belongsTo(BillingPaymentMethod::class, 'payment_method_id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(BillingPaymentAllocation::class, 'payment_id');
    }
}

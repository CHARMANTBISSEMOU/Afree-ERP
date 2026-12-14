<?php

declare(strict_types=1);

namespace Afree\Inventory\Infrastructure\Models;

use Afree\Inventory\Domain\AdjustmentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

final class StockAdjustment extends Model
{
    use HasUuids;

    protected $table = 'inventory_adjustments';

    protected $fillable = [
        'organization_id', 'reference', 'warehouse_id', 'status', 'reason', 'notes',
        'created_by', 'updated_by', 'validated_by', 'validated_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => AdjustmentStatus::class,
            'validated_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StockAdjustmentLine::class, 'adjustment_id');
    }

    protected static function booted(): void
    {
        // Règle : seul un brouillon peut être modifié. Un inventaire validé ou annulé est figé.
        static::updating(function (self $adjustment): void {
            if ($adjustment->getRawOriginal('status') !== AdjustmentStatus::Draft->value) {
                throw new LogicException('Un inventaire validé ou annulé ne peut plus être modifié.');
            }
        });
        static::deleting(function (): void {
            throw new LogicException('Un inventaire ne se supprime pas : annulez-le.');
        });
    }
}
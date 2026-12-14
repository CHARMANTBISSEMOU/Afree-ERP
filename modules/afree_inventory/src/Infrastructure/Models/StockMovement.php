<?php
declare(strict_types=1);

namespace Afree\Inventory\Infrastructure\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

final class StockMovement extends Model
{
    use HasUuids;

    protected $table = 'inventory_movements';

    protected $fillable = [
        'organization_id', 'product_id', 'warehouse_id', 'type', 'quantity', 'reason',
        'source_reference', 'idempotency_key', 'request_hash', 'transfer_group_id', 'status', 'created_by',
    ];

    protected $hidden = ['request_hash'];

    protected static function booted(): void
    {
        // Règle : un mouvement validé n'est jamais réécrit ni supprimé.
        static::updating(function (): void {
            throw new LogicException('Un mouvement validé ne peut pas être modifié. Créez une opération corrective.');
        });
        static::deleting(function (): void {
            throw new LogicException('Un mouvement validé ne peut pas être supprimé.');
        });
    }
}
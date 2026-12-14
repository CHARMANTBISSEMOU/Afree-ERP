<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Inventory\Contracts\Dto\WarehouseSummary;
use Afree\Inventory\Domain\InventoryDomainException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class WarehouseService
{
    public static function normalizeCode(string $code): string
    {
        return mb_strtoupper(trim($code), 'UTF-8');
    }

    /**
     * @param array{q?: ?string, status?: ?string} $filters
     */
    public function paginate(string $organizationId, array $filters = [], int $perPage = 25): LengthAwarePaginator
    {
        $query = DB::table('inventory_warehouses')
            ->where('organization_id', $organizationId);

        $status = $filters['status'] ?? 'all';
        if (in_array($status, ['active', 'inactive'], true)) {
            $query->where('status', $status);
        }

        $search = trim((string) ($filters['q'] ?? ''));
        if ($search !== '') {
            $pattern = '%'.strtr(mb_strtolower($search, 'UTF-8'), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function ($group) use ($pattern): void {
                $group->whereRaw("LOWER(code) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(name) LIKE ? ESCAPE '!'", [$pattern])
                    ->orWhereRaw("LOWER(COALESCE(location, '')) LIKE ? ESCAPE '!'", [$pattern]);
            });
        }

        return $query
            ->orderByDesc('is_default')
            ->orderBy('selection_priority')
            ->orderBy('name')
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /** @return list<WarehouseSummary> */
    public function list(string $organizationId, bool $activeOnly = true): array
    {
        $query = DB::table('inventory_warehouses')
            ->where('organization_id', $organizationId);

        if ($activeOnly) {
            $query->where('status', 'active');
        }

        return $query
            ->orderByDesc('is_default')
            ->orderBy('selection_priority')
            ->orderBy('code')
            ->orderBy('id')
            ->get()
            ->map(self::toSummary(...))
            ->all();
    }

    public function find(string $organizationId, string $warehouseId): ?object
    {
        if (!Str::isUuid($organizationId) || !Str::isUuid($warehouseId)) {
            return null;
        }

        return DB::table('inventory_warehouses')
            ->where('organization_id', $organizationId)
            ->where('id', $warehouseId)
            ->first();
    }

    public function resolveDefault(string $organizationId): ?WarehouseSummary
    {
        if (!Str::isUuid($organizationId)) {
            return null;
        }

        $row = DB::table('inventory_warehouses')
            ->where('organization_id', $organizationId)
            ->where('status', 'active')
            ->orderByDesc('is_default')
            ->orderBy('selection_priority')
            ->orderBy('code')
            ->orderBy('id')
            ->first();

        return $row ? self::toSummary($row) : null;
    }

    /**
     * @param array{
     *   code: string,
     *   name: string,
     *   location?: ?string,
     *   description?: ?string,
     *   status?: string,
     *   is_default?: bool,
     *   selection_priority?: int,
     *   selection_notes?: ?string
     * } $data
     */
    public function create(string $organizationId, array $data): WarehouseSummary
    {
        $code = self::normalizeCode($data['code']);
        $name = trim($data['name']);
        $status = $data['status'] ?? 'active';
        $isDefault = (bool) ($data['is_default'] ?? false);
        $priority = max(1, (int) ($data['selection_priority'] ?? 100));

        if (!in_array($status, ['active', 'inactive'], true)) {
            throw new InventoryDomainException('inventory.warehouse_invalid_status', 'Statut d’entrepôt invalide.');
        }

        if ($isDefault && $status !== 'active') {
            throw new InventoryDomainException('inventory.warehouse_inactive_default', 'Un entrepôt par défaut doit être actif.');
        }

        $id = (string) Str::uuid();

        DB::transaction(function () use ($organizationId, $id, $code, $name, $status, $isDefault, $priority, $data): void {
            DB::table('inventory_warehouses')
                ->where('organization_id', $organizationId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            if ($isDefault) {
                DB::table('inventory_warehouses')
                    ->where('organization_id', $organizationId)
                    ->where('is_default', true)
                    ->update(['is_default' => false, 'updated_at' => now()]);
            }

            $now = now();
            DB::table('inventory_warehouses')->insert([
                'id' => $id,
                'organization_id' => $organizationId,
                'code' => $code,
                'name' => $name,
                'location' => self::nullableTrim($data['location'] ?? null),
                'description' => self::nullableTrim($data['description'] ?? null),
                'status' => $status,
                'is_default' => $isDefault,
                'selection_priority' => $priority,
                'selection_notes' => self::nullableTrim($data['selection_notes'] ?? null),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }, 3);

        return self::toSummary($this->find($organizationId, $id));
    }

    /**
     * @param array{
     *   code?: string,
     *   name?: string,
     *   location?: ?string,
     *   description?: ?string,
     *   status?: string,
     *   is_default?: bool,
     *   selection_priority?: int,
     *   selection_notes?: ?string
     * } $data
     */
    public function update(string $organizationId, string $warehouseId, array $data): WarehouseSummary
    {
        DB::transaction(function () use ($organizationId, $warehouseId, $data): void {
            $warehouses = DB::table('inventory_warehouses')
                ->where('organization_id', $organizationId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $current = $warehouses->get($warehouseId);
            if ($current === null) {
                throw new InventoryDomainException('inventory.warehouse_not_found', 'Entrepôt introuvable.');
            }

            $status = $data['status'] ?? $current->status;
            if (!in_array($status, ['active', 'inactive'], true)) {
                throw new InventoryDomainException('inventory.warehouse_invalid_status', 'Statut d’entrepôt invalide.');
            }

            $isDefault = array_key_exists('is_default', $data)
                ? (bool) $data['is_default']
                : (bool) $current->is_default;

            if ($isDefault && $status !== 'active') {
                throw new InventoryDomainException('inventory.warehouse_inactive_default', 'Un entrepôt par défaut doit être actif.');
            }

            if ($isDefault) {
                DB::table('inventory_warehouses')
                    ->where('organization_id', $organizationId)
                    ->where('id', '!=', $warehouseId)
                    ->where('is_default', true)
                    ->update(['is_default' => false, 'updated_at' => now()]);
            }

            DB::table('inventory_warehouses')
                ->where('organization_id', $organizationId)
                ->where('id', $warehouseId)
                ->update([
                    'code' => array_key_exists('code', $data) ? self::normalizeCode((string) $data['code']) : $current->code,
                    'name' => array_key_exists('name', $data) ? trim((string) $data['name']) : $current->name,
                    'location' => array_key_exists('location', $data) ? self::nullableTrim($data['location']) : $current->location,
                    'description' => array_key_exists('description', $data) ? self::nullableTrim($data['description']) : $current->description,
                    'status' => $status,
                    'is_default' => $isDefault,
                    'selection_priority' => array_key_exists('selection_priority', $data)
                        ? max(1, (int) $data['selection_priority'])
                        : (int) $current->selection_priority,
                    'selection_notes' => array_key_exists('selection_notes', $data)
                        ? self::nullableTrim($data['selection_notes'])
                        : $current->selection_notes,
                    'updated_at' => now(),
                ]);
        }, 3);

        return self::toSummary($this->find($organizationId, $warehouseId));
    }

    public function setDefault(string $organizationId, string $warehouseId): WarehouseSummary
    {
        return $this->update($organizationId, $warehouseId, ['is_default' => true]);
    }

    public static function toSummary(object $row): WarehouseSummary
    {
        return new WarehouseSummary(
            id: $row->id,
            code: $row->code,
            name: $row->name,
            location: $row->location,
            status: $row->status,
            isDefault: (bool) $row->is_default,
            selectionPriority: (int) $row->selection_priority,
            selectionNotes: $row->selection_notes ?? null,
        );
    }

    private static function nullableTrim(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }
        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}

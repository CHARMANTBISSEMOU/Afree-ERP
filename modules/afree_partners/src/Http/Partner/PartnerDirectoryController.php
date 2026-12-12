<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Partner;

use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class PartnerDirectoryController
{
    public function __invoke(Request $request, PartnersGate $gate, string $role): View
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        $permissions = [];
        foreach (['customer', 'supplier'] as $type) {
            foreach (['read', 'create'] as $action) {
                $permissions[$type][$action] = $gate->allows($userId, $organizationId, PartnersGate::code($type, $action));
            }
        }
        abort_unless($permissions[$role]['read'], 403);

        $q = is_string($request->query('q')) ? mb_substr(trim($request->query('q')), 0, 120) : '';
        $requestedState = $request->query('state', 'active');
        $state = in_array($requestedState, ['active', 'archived', 'all'], true) ? $requestedState : 'active';
        $query = Partner::query()->forOrganization($organizationId)
            ->where($role === 'supplier' ? 'is_supplier' : 'is_customer', true)
            ->when($state !== 'all', fn (Builder $builder) => $builder->where('status', $state))
            ->when($q !== '', static function (Builder $builder) use ($q): void {
                $pattern = '%'.strtr(mb_strtolower($q), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $builder->where(function (Builder $matching) use ($pattern): void {
                    foreach (['name', 'trade_name', 'reference', 'tax_id', 'email'] as $column) {
                        $matching->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$pattern]);
                    }
                });
            });

        return view('partners::directory.index', [
            'partners' => $query->orderBy('name')->orderBy('id')->paginate(15)->appends(['q' => $q, 'state' => $state]),
            'permissions' => $permissions,
            'role' => $role,
            'q' => $q,
            'state' => $state,
        ]);
    }
}

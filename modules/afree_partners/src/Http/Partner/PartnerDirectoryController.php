<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Partner;

use Afree\Partners\Application\Listing\PartnerListing;
use Afree\Partners\Http\Listing\PartnerListRequest;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

/**
 * Prépare les données de l'annuaire web d'un rôle client ou fournisseur.
 *
 * Concepts POO / PHP utilisés :
 * - Contrôleur invocable : Laravel appelle `__invoke()` pour cette route.
 * - Injection de dépendances par méthode : Laravel fournit la requête, le listing et le contrôle d'accès.
 * - Responsabilité de présentation : prépare les données de la vue, tandis que `PartnerListing` construit la requête.
 */
final class PartnerDirectoryController
{
    public function __invoke(PartnerListRequest $request, PartnerListing $listing, PartnersGate $gate, string $role): View
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless(in_array($role, PartnersGate::ROLES, true), 404);
        $permissions = [];
        foreach (['customer', 'supplier'] as $type) {
            foreach (['read', 'create'] as $action) {
                $permissions[$type][$action] = $gate->allows($userId, $organizationId, PartnersGate::code($type, $action));
            }
        }
        $permissions['import'] = $gate->allows($userId, $organizationId, PartnersGate::code('import', 'run'));
        abort_unless($permissions[$role]['read'], 403);

        $filters = $request->filters();
        $q = (string) ($filters['q'] ?? '');
        $state = $filters['state'] ?? $filters['status'] ?? 'active';
        $filters['status'] = $state;
        $partners = $listing->paginate($organizationId, $role, $filters);
        $categories = Schema::hasTable('partners_categories')
            ? DB::table('partners_categories')->where('organization_id', $organizationId)
                ->whereNull('deleted_at')->where('is_active', true)->orderBy('name')->get(['id', 'name'])
            : collect();

        return view('partners::directory.index', [
            'partners' => $partners,
            'categories' => $categories,
            'permissions' => $permissions,
            'role' => $role,
            'q' => $q,
            'state' => $state,
            'sort' => $filters['sort'] ?? 'name',
            'direction' => $filters['direction'] ?? 'asc',
            'perPage' => $filters['per_page'] ?? 15,
            'categoryId' => $filters['category_id'] ?? '',
        ]);
    }
}

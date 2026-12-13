<?php

declare(strict_types=1);

namespace Afree\Organisation\Http\Controllers;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Organisation\Contracts\Services\OrganizationProfileQuery;
use Afree\Organisation\Http\Requests\UpdateOrganizationProfileRequest;
use Afree\Organisation\OrganizationProfileUpdated;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Points d'entrée API du profil officiel de l'organisation active.
 *
 * L'organisation est toujours lue depuis le contexte serveur (RequireActiveOrganization) :
 * aucun organization_id transmis par le client n'est pris en compte.
 */
final class OrganizationProfileApiController
{
    public function __construct(
        private readonly OrganizationContext $context,
        private readonly OrganizationProfileQuery $profiles,
    ) {}

    public function show(Request $request): JsonResponse
    {
        $organizationId = $this->authorize($request, 'org.profil.lire');
        $profile = $this->profiles->findByOrganization($organizationId);

        return response()->json([
            'initialized' => $profile !== null,
            'data' => $profile?->toArray(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function update(UpdateOrganizationProfileRequest $request): JsonResponse
    {
        $organizationId = $this->authorize($request, 'org.profil.modifier');
        $data = $request->validated();

        $changes = array_replace(array_fill_keys([
            'numero_identification',
            'adresse',
            'pays',
            'ville',
            'courriel',
            'telephone',
            'latitude',
            'longitude',
        ], null), $data);

        DB::transaction(function () use ($organizationId, $changes): void {
            $now = now();
            DB::table('org_profils')->upsert([[
                ...$changes,
                'id' => (string) Str::uuid(),
                'organization_id' => $organizationId,
                'cree_le' => $now,
                'modifie_le' => $now,
            ]], ['organization_id'], [...array_keys($changes), 'modifie_le']);

            $profileId = (string) DB::table('org_profils')
                ->where('organization_id', $organizationId)
                ->value('id');

            DB::afterCommit(static fn () => event(new OrganizationProfileUpdated($organizationId, $profileId)));
        });

        $profile = $this->profiles->findByOrganization($organizationId);

        return response()->json([
            'initialized' => $profile !== null,
            'data' => $profile?->toArray(),
        ])->header('Cache-Control', 'private, no-store');
    }

    private function authorize(Request $request, string $permission): string
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;

        abort_unless(
            $this->context->hasRole($userId, $organizationId, 'admin')
                || $this->context->permits($userId, $organizationId, $permission)
                || ($permission === 'org.profil.lire' && $this->context->permits($userId, $organizationId, 'afree.home.read')),
            403
        );

        return $organizationId;
    }
}

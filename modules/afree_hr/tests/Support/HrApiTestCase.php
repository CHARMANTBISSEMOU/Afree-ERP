<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Support;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Classe de test abstraite : la base commune des tests d'API, que PHPUnit n'exécute pas elle-même.
 * - Les tests utilisent les services enregistrés dans HrServiceProvider.
 * - actingAs() et withSession() : simulent un utilisateur connecté qui travaille dans une organisation.
 *
 * Base des tests d'API des ressources humaines.
 */
abstract class HrApiTestCase extends TestCase
{
    use HrTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Seuls les droits précis comptent dans ces tests : le repli sur le droit général du module est coupé.
        config(['hr.permissions_fallback' => false]);

    }

    /**
     * Connecte un nouveau membre de l'organisation, avec exactement ces droits précis,
     * en plus de l'accès au module (sauf si $moduleAccess vaut false).
     *
     * @param  list<string>  $permissions
     */
    protected function asMember(string $organizationId, array $permissions = [], bool $moduleAccess = true): static
    {
        $user = $this->memberWith($organizationId, $permissions, $moduleAccess);

        return $this->actingAs($user)->withSession(['organization_id' => $organizationId]);
    }
}

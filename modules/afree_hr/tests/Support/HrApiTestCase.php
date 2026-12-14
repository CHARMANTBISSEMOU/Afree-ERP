<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Support;

use Afree\Hr\Application\EventPublisher;
use Afree\Hr\Application\UserDirectory;
use Afree\Hr\Contracts\Services\DepartmentQuery;
use Afree\Hr\Contracts\Services\TeamQuery;
use Afree\Hr\Domain\DepartmentRepository;
use Afree\Hr\Domain\TeamMemberRepository;
use Afree\Hr\Domain\TeamRepository;
use Afree\Hr\Infrastructure\Adapters\OrganizationContextUserDirectory;
use Afree\Hr\Infrastructure\Events\LaravelEventPublisher;
use Afree\Hr\Infrastructure\Queries\EloquentDepartmentQuery;
use Afree\Hr\Infrastructure\Queries\EloquentTeamQuery;
use Afree\Hr\Infrastructure\Repositories\EloquentDepartmentRepository;
use Afree\Hr\Infrastructure\Repositories\EloquentTeamMemberRepository;
use Afree\Hr\Infrastructure\Repositories\EloquentTeamRepository;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Classe de test abstraite : la base commune des tests d'API, que PHPUnit n'exécute pas elle-même.
 * - $this->app->bind(interface, classe) : dit à Laravel quelle classe fournir quand on demande une interface.
 *   C'est le rôle que tiendra HrServiceProvider dans l'application.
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

        $this->app->bind(DepartmentRepository::class, EloquentDepartmentRepository::class);
        $this->app->bind(TeamRepository::class, EloquentTeamRepository::class);
        $this->app->bind(TeamMemberRepository::class, EloquentTeamMemberRepository::class);
        $this->app->bind(DepartmentQuery::class, EloquentDepartmentQuery::class);
        $this->app->bind(TeamQuery::class, EloquentTeamQuery::class);
        $this->app->bind(EventPublisher::class, LaravelEventPublisher::class);
        $this->app->bind(UserDirectory::class, OrganizationContextUserDirectory::class);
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
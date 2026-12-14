<?php

declare(strict_types=1);

namespace Afree\Partners\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Partners\PartnersServiceProvider;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ordre des contrôles, aligné sur le socle : module inactif => 404 (on ne révèle pas son existence),
 * puis absence de la permission d'accès au module => 403.
 * À placer après RequireActiveOrganization (sans paramètre), qui vérifie l'appartenance à l'entreprise
 * et renseigne l'attribut organization_id.
 *
 * Concepts POO / PHP utilisés :
 * - Middleware : objet qui reçoit la requête, peut l'arrêter (abort) ou la passer au suivant avec $next($request) ; c'est le patron « chaîne de responsabilité ».
 * - Closure : $next est une fonction anonyme passée en paramètre ; le type Closure le garantit.
 * - Opérateur ?? : donne null si une clé du tableau imbriqué manque, sans avertissement.
 */
final class EnsurePartnersActive
{
    public function __construct(
        private readonly ModuleLifecycle $modules,
        private readonly OrganizationContext $context,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);
        $state = $this->modules->entries($organizationId)[PartnersServiceProvider::MODULE_ID]['state'] ?? null;
        abort_unless($state === 'active', 404);
        $permission = ModuleLifecycle::permission(PartnersServiceProvider::MODULE_ID);
        abort_unless($this->context->permits((int) $request->user()->id, $organizationId, $permission), 403);

        if (! Schema::hasTable('partners_partners')) {
            return PartnersSchema::unavailable($request);
        }

        return $next($request);
    }
}

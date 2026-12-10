<?php
declare(strict_types=1);
namespace Afree\Base\Security;
use Afree\Base\Tenancy\OrganizationContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
final class RequireActiveOrganization
{
    public function __construct(private OrganizationContext $context) {}
    public function handle(Request $request, Closure $next, ?string $permission = null): Response
    {
        $user = $request->user();
        $id = $request->session()->get('organization_id');
        abort_unless($user && is_string($id) && $this->context->allows((int)$user->id, $id), 403);
        abort_if($permission !== null && !$this->context->permits((int)$user->id, $id, $permission), 403);
        $request->attributes->set('organization_id', $id);
        return $next($request);
    }
}

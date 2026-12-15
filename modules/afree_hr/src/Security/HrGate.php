<?php

declare(strict_types=1);

namespace Afree\Hr\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Hr\HrServiceProvider;
use Illuminate\Support\Facades\DB;

/**
 * Concepts POO / PHP utilisés :
 * - Constante de classe CODES : la liste des permissions que le module déclare, au format module.ressource.action.
 * - Injection de dépendances : le constructeur reçoit OrganizationContext, que Laravel fournit tout seul.
 * - Cache dans une propriété ($known) : on ne demande à la base qu'une fois si un code existe.
 *
 * Repli en attendant le socle : tant qu'un code n'est pas déclaré dans la table des permissions du socle,
 * le droit d'accès général au module RH suffit. Dès que le code est déclaré, seul le droit précis compte.
 * Le repli se coupe avec config('hr.permissions_fallback', false) = false.
 */
final class HrGate
{
    /** @var list<string> Codes que le module déclare. Cette liste doit rester identique à celle de module.json. */
    public const CODES = [
        'hr.employee.read', 'hr.employee.read_self', 'hr.employee.create', 'hr.employee.update',
        'hr.employee.terminate', 'hr.employee.rehire',
        'hr.position.read', 'hr.position.create', 'hr.position.update', 'hr.position.delete',
        'hr.contract.read', 'hr.contract.create', 'hr.contract.update', 'hr.contract.delete',
        'hr.contract.read_document', 'hr.contract.upload_document',
        'hr.attendance.read', 'hr.attendance.write', 'hr.attendance.correct',
        'hr.department.read', 'hr.department.create', 'hr.department.update', 'hr.department.delete',
        'hr.team.read', 'hr.team.create', 'hr.team.update', 'hr.team.delete',
        'hr.team_member.read', 'hr.team_member.add', 'hr.team_member.remove',
        'hr.leave.read', 'hr.leave.request', 'hr.leave.update', 'hr.leave.cancel', 'hr.leave.approve', 'hr.leave.history',
        'hr.leave_type.read', 'hr.leave_type.create', 'hr.leave_type.update',
        'hr.leave_balance.read', 'hr.leave_balance.manage',
    ];

    /** @var array<string, bool> */
    private array $known = [];

    public function __construct(private readonly OrganizationContext $context) {}

    public function allows(int $userId, string $organizationId, string $code): bool
    {
        if ($this->context->permits($userId, $organizationId, $code)) {
            return true;
        }

        if (str_starts_with($code, 'hr.leave') || ! config('hr.permissions_fallback', false) || $this->codeExists($code)) {
            return false;
        }

        return $this->context->permits($userId, $organizationId, ModuleLifecycle::permission(HrServiceProvider::MODULE_ID));
    }

    private function codeExists(string $code): bool
    {
        return $this->known[$code] ??= DB::table('base_permissions')->where('code', $code)->exists();
    }
}

<?php

declare(strict_types=1);

namespace Afree\Reporting\Security;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Support\Facades\DB;

/**
 * Contrôle fin des permissions du module Pilotage (cahier des charges §6).
 *
 * Concepts POO / PHP utilisés :
 * - Encapsulation : centralise la vérification d'un code fin (ex. reporting.report.run) avec repli maîtrisé.
 * - Promotion de propriété readonly (PHP 8.1) : dépendance injectée une fois pour toutes.
 * - Mémoïsation avec ??= : évite de relire base_permissions plusieurs fois pour le même code.
 */
final class ReportingGate
{
    public const PERMISSION_REPORT_RUN = 'reporting.report.run';

    public const PERMISSION_EXPORT_RUN = 'reporting.export.run';

    public const CODES = [
        'reporting.dashboard.read',
        'reporting.dashboard.manage',
        'reporting.kpi.read',
        self::PERMISSION_REPORT_RUN,
        self::PERMISSION_EXPORT_RUN,
        'reporting.rule.manage',
    ];

    /** @var array<string, bool> */
    private array $known = [];

    public function __construct(private readonly OrganizationContext $context) {}

    public function allows(int $userId, string $organizationId, string $code): bool
    {
        if ($this->context->permits($userId, $organizationId, $code)) {
            return true;
        }

        if (! config('reporting.permissions_fallback', true) || $this->codeExists($code)) {
            return false;
        }

        foreach (config('reporting.module_ids', ['afree_reporting', 'afree_reports']) as $moduleId) {
            if ($this->context->permits($userId, $organizationId, ModuleLifecycle::permission((string) $moduleId))) {
                return true;
            }
        }

        return false;
    }

    private function codeExists(string $code): bool
    {
        return $this->known[$code] ??= DB::table('base_permissions')->where('code', $code)->exists();
    }
}

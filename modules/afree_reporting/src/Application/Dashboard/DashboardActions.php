<?php

declare(strict_types=1);

namespace Afree\Reporting\Application\Dashboard;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Base\Tenancy\OrganizationContext;
use Afree\Reporting\Domain\Alert\LowStockRule;
use Afree\Reporting\Domain\Alert\OverdueInvoiceRule;
use Afree\Reporting\ReportingServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

final class DashboardActions
{
    private const ROW_LIMIT = 3;

    public function __construct(
        private readonly OrganizationContext $organizations,
        private readonly ModuleLifecycle $modules,
    ) {}

    /**
     * Alerts are saved exceptions, not a live balance or a filtered period metric.
     *
     * @return array{link: ?string, groups: list<array{title: string, count: ?int, rows: list<string>}>}|null
     */
    public function build(string $org, int $userId, ?string $timezone = null): ?array
    {
        $reporting = ReportingServiceProvider::CATALOG_ID;
        if (! $this->organizations->permits($userId, $org, 'reporting.alert.read')
            || ! $this->organizations->permits($userId, $org, ModuleLifecycle::permission($reporting))) {
            return null;
        }

        $active = $this->modules->activeModuleIds($org);
        if (! in_array($reporting, $active, true)) {
            return null;
        }

        $available = Schema::hasTable('reporting_alerts');

        return [
            'link' => $available && Route::has('reporting.alerts.index') ? route('reporting.alerts.index') : null,
            'groups' => [
                $this->group($org, 'Factures en retard', OverdueInvoiceRule::CODE, $available && in_array('afree_billing', $active, true)),
                $this->group($org, 'Stocks bas', LowStockRule::CODE, $available && in_array('afree_inventory', $active, true)),
            ],
        ];
    }

    /** @return array{title: string, count: ?int, rows: list<string>} */
    private function group(string $org, string $title, string $rule, bool $available): array
    {
        if (! $available) {
            return ['title' => $title, 'count' => null, 'rows' => []];
        }

        $query = DB::table('reporting_alerts')
            ->where('organization_id', $org)
            ->where('rule_code', $rule)
            ->whereNotNull('active_key')
            ->whereIn('status', ['open', 'acknowledged']);

        $count = $query->count();
        $rows = $count > 0
            ? $query->orderByDesc('created_at')->orderByDesc('id')->limit(self::ROW_LIMIT)
                ->pluck('message')->map(static fn (mixed $message): string => (string) $message)->all()
            : [];

        return ['title' => $title, 'count' => $count, 'rows' => array_values($rows)];
    }
}

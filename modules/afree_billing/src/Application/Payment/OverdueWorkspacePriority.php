<?php

declare(strict_types=1);

namespace Afree\Billing\Application\Payment;

use Afree\Base\Modules\Contracts\WorkspacePrioritySource;
use Afree\Base\Modules\ModuleLifecycle;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Illuminate\Support\Facades\Route;

final readonly class OverdueWorkspacePriority implements WorkspacePrioritySource
{
    public function __construct(private ReceivablesQuery $receivables) {}

    public function priority(string $organizationId, array $activeModules, array $permissions): ?array
    {
        if (! in_array('afree_billing', $activeModules, true)
            || ! isset($permissions[ModuleLifecycle::permission('afree_billing')], $permissions['billing.payment.read'])
            || ! Route::has('billing.receivables.index')
            || ! $this->receivables->hasOverdue($organizationId)) {
            return null;
        }

        return [
            'id' => 'overdue-invoices',
            'rank' => 10,
            'title' => 'Factures échues',
            'description' => 'Des factures dont l’échéance est dépassée restent à encaisser.',
            'label' => 'Voir les factures échues',
            'url' => route('billing.receivables.index', ['state' => 'overdue']),
        ];
    }
}

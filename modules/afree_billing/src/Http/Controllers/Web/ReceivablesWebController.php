<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Web;

use Afree\Billing\Application\Payment\DetectOverdueInvoicesService;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Security\BillingGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

final class ReceivablesWebController
{
    public function __construct(private readonly BillingGate $gate) {}

    public function index(Request $request, ReceivablesQuery $receivables): View
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.read'), 403);

        $search = trim((string) $request->query('q', ''));
        $customerFilter = trim((string) $request->query('customer_id', ''));
        $stateFilter = trim((string) $request->query('state', 'all'));
        $dueBefore = trim((string) $request->query('due_before', ''));

        $allOpen = $receivables->listOpenReceivables(
            $organizationId,
            $customerFilter !== '' ? $customerFilter : null,
            null,
            500,
        );

        $filtered = array_values(array_filter($allOpen, static function ($item) use ($search, $stateFilter, $dueBefore): bool {
            if ($search !== '') {
                $needle = mb_strtolower($search);
                $haystack = mb_strtolower($item->invoiceNumber.' '.$item->customerName.' '.($item->customerReference ?? ''));
                if (! str_contains($haystack, $needle)) {
                    return false;
                }
            }
            if ($stateFilter === 'overdue' && ! $item->isOverdue) {
                return false;
            }
            if ($stateFilter === 'upcoming' && $item->isOverdue) {
                return false;
            }
            if ($dueBefore !== '' && ($item->dueDate === null || $item->dueDate > $dueBefore)) {
                return false;
            }

            return true;
        }));

        $totalOpen = 0;
        $totalOverdue = 0;
        $overdueCount = 0;
        $upcomingCount = 0;
        foreach ($allOpen as $row) {
            $totalOpen += $row->balanceAmount;
            if ($row->isOverdue) {
                $overdueCount++;
                $totalOverdue += $row->balanceAmount;
            } else {
                $upcomingCount++;
            }
        }

        $customers = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['issued', 'partially_paid'])
            ->where('balance_amount', '>', 0)
            ->select('customer_id', 'customer_name')
            ->distinct()
            ->orderBy('customer_name')
            ->get();

        return view('billing::payments.receivables', [
            'receivables' => $filtered,
            'customers' => $customers,
            'defaultCurrency' => (string) config('billing.default_currency', 'XAF'),
            'canCreate' => $this->gate->allows($userId, $organizationId, 'billing.payment.create'),
            'kpis' => [
                'openCount' => count($allOpen),
                'totalOpen' => $totalOpen,
                'overdueCount' => $overdueCount,
                'totalOverdue' => $totalOverdue,
                'upcomingCount' => $upcomingCount,
            ],
            'filters' => [
                'q' => $search,
                'customer_id' => $customerFilter,
                'state' => $stateFilter,
                'due_before' => $dueBefore,
            ],
        ]);
    }

    public function detectOverdue(Request $request, DetectOverdueInvoicesService $service): RedirectResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.create'), 403);

        $events = $service->handle($organizationId);

        return redirect()
            ->route('billing.receivables.index')
            ->with('status', __('billing::billing.receivables.detected_notice', ['count' => count($events)]));
    }
}

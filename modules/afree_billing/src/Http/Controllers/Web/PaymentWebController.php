<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Web;

use Afree\Billing\Application\Payment\AllocatePayment;
use Afree\Billing\Application\Payment\EnsureDefaultPaymentMethods;
use Afree\Billing\Application\Payment\RecordPayment;
use Afree\Billing\Application\Payment\RecordPaymentInput;
use Afree\Billing\Contracts\Exceptions\BillingException;
use Afree\Billing\Contracts\Services\ReceivablesQuery;
use Afree\Billing\Domain\Money;
use Afree\Billing\Domain\Payment\PaymentMethodCode;
use Afree\Billing\Http\Requests\AllocatePaymentRequest;
use Afree\Billing\Http\Requests\StorePaymentRequest;
use Afree\Billing\Infrastructure\Models\BillingInvoice;
use Afree\Billing\Infrastructure\Models\BillingPayment;
use Afree\Billing\Infrastructure\Repositories\EloquentPaymentQuery;
use Afree\Billing\Security\BillingGate;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

final class PaymentWebController
{
    public function __construct(
        private readonly BillingGate $gate,
        private readonly EloquentPaymentQuery $paymentQuery,
    ) {}

    public function index(Request $request, ReceivablesQuery $receivables): View
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.read'), 403);

        $search = trim((string) $request->query('q', ''));
        $customerFilter = trim((string) $request->query('customer_id', ''));
        $methodFilter = trim((string) $request->query('method', ''));
        $allocationState = trim((string) $request->query('allocation_state', 'all'));
        $fromDate = trim((string) $request->query('from', ''));
        $toDate = trim((string) $request->query('to', ''));

        $query = BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->with(['method', 'allocations.invoice']);

        if ($search !== '') {
            $like = '%'.addcslashes(mb_strtolower($search), '%_\\').'%';
            $query->where(function ($sub) use ($like): void {
                $sub->whereRaw('LOWER(customer_name) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(customer_reference, \'\')) LIKE ?', [$like])
                    ->orWhereRaw('LOWER(COALESCE(reference, \'\')) LIKE ?', [$like])
                    ->orWhereHas('allocations.invoice', static function ($inv) use ($like): void {
                        $inv->whereRaw('LOWER(COALESCE(invoice_number, \'\')) LIKE ?', [$like]);
                    });
            });
        }

        if ($customerFilter !== '') {
            $query->where('customer_id', $customerFilter);
        }
        if ($methodFilter !== '') {
            $query->where('method_code', $methodFilter);
        }
        if ($allocationState === 'unallocated') {
            $query->where('allocated_amount', 0);
        } elseif ($allocationState === 'partial') {
            $query->where('allocated_amount', '>', 0)->where('unallocated_amount', '>', 0);
        } elseif ($allocationState === 'allocated') {
            $query->where('unallocated_amount', 0);
        }
        if ($fromDate !== '') {
            $query->whereDate('payment_date', '>=', $fromDate);
        }
        if ($toDate !== '') {
            $query->whereDate('payment_date', '<=', $toDate);
        }

        $payments = $query
            ->orderByDesc('payment_date')
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString();

        $totalsRow = BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->selectRaw('COALESCE(SUM(amount), 0) as total_amount, COALESCE(SUM(allocated_amount), 0) as total_allocated, COALESCE(SUM(unallocated_amount), 0) as total_unallocated, COUNT(*) as total_count')
            ->first();

        $overdueList = $receivables->listOverdue($organizationId, null, 500);
        $overdueTotal = array_sum(array_map(static fn ($r): int => $r->balanceAmount, $overdueList));
        $defaultCurrency = (string) config('billing.default_currency', 'XAF');

        $customers = BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->select('customer_id', 'customer_name')
            ->distinct()
            ->orderBy('customer_name')
            ->get();

        return view('billing::payments.index', [
            'payments' => $payments,
            'paymentQuery' => $this->paymentQuery,
            'canCreate' => $this->gate->allows($userId, $organizationId, 'billing.payment.create'),
            'defaultCurrency' => $defaultCurrency,
            'kpis' => [
                'count' => (int) ($totalsRow->total_count ?? 0),
                'collected' => (int) ($totalsRow->total_amount ?? 0),
                'allocated' => (int) ($totalsRow->total_allocated ?? 0),
                'unallocated' => (int) ($totalsRow->total_unallocated ?? 0),
                'outstanding' => $receivables->organizationOutstandingTotal($organizationId, $defaultCurrency),
                'overdueCount' => count($overdueList),
                'overdueTotal' => $overdueTotal,
            ],
            'customers' => $customers,
            'methods' => PaymentMethodCode::cases(),
            'filters' => [
                'q' => $search,
                'customer_id' => $customerFilter,
                'method' => $methodFilter,
                'allocation_state' => $allocationState,
                'from' => $fromDate,
                'to' => $toDate,
            ],
        ]);
    }

    public function create(
        Request $request,
        EnsureDefaultPaymentMethods $ensureMethods,
        PartnerSearch $partnerSearch,
    ): View {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.create'), 403);

        $methods = $ensureMethods->handle($organizationId);
        $openInvoices = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['issued', 'partially_paid'])
            ->where('balance_amount', '>', 0)
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('due_date')
            ->orderBy('invoice_number')
            ->get();

        $customerOptions = [];
        foreach ($partnerSearch->search($organizationId, '', 'customer', 100) as $partner) {
            $customerOptions[$partner->id] = [
                'id' => $partner->id,
                'reference' => $partner->reference,
                'name' => $partner->name,
            ];
        }
        foreach ($openInvoices as $invoice) {
            $cid = (string) $invoice->customer_id;
            if (! isset($customerOptions[$cid])) {
                $customerOptions[$cid] = [
                    'id' => $cid,
                    'reference' => $invoice->customer_reference ?? '',
                    'name' => $invoice->customer_name,
                ];
            }
        }
        uasort($customerOptions, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        $selectedInvoiceId = trim((string) $request->query('invoice_id', ''));
        $selectedCustomerId = trim((string) $request->query('customer_id', ''));
        if ($selectedInvoiceId !== '') {
            $matched = $openInvoices->firstWhere('id', $selectedInvoiceId);
            if ($matched !== null) {
                $selectedCustomerId = (string) $matched->customer_id;
            }
        }
        if ($selectedCustomerId === '' && $openInvoices->isNotEmpty()) {
            $selectedCustomerId = (string) $openInvoices->first()->customer_id;
        }

        $today = now()->toDateString();
        $invoicesPayload = $openInvoices->map(static function (BillingInvoice $invoice) use ($today): array {
            $dueDate = $invoice->due_date?->format('Y-m-d');
            $isOverdue = $dueDate !== null && $dueDate < $today && (int) $invoice->balance_amount > 0;

            return [
                'id' => (string) $invoice->id,
                'invoice_number' => (string) ($invoice->invoice_number ?? $invoice->id),
                'customer_id' => (string) $invoice->customer_id,
                'customer_name' => (string) $invoice->customer_name,
                'currency' => (string) $invoice->currency,
                'status' => (string) $invoice->status,
                'total_amount' => (int) $invoice->total_amount,
                'paid_amount' => (int) $invoice->paid_amount,
                'balance_amount' => (int) $invoice->balance_amount,
                'due_date' => $dueDate,
                'is_overdue' => $isOverdue,
                'precision' => Money::precision((string) $invoice->currency),
                'symbol' => Money::symbol((string) $invoice->currency),
                'balance_formatted' => Money::format((int) $invoice->balance_amount, (string) $invoice->currency),
                'total_formatted' => Money::format((int) $invoice->total_amount, (string) $invoice->currency),
                'paid_formatted' => Money::format((int) $invoice->paid_amount, (string) $invoice->currency),
            ];
        })->values()->all();

        return view('billing::payments.create', [
            'methods' => $methods,
            'customers' => array_values($customerOptions),
            'invoices' => $invoicesPayload,
            'currencies' => Money::currencies(),
            'defaultCurrency' => (string) config('billing.default_currency', 'XAF'),
            'selectedCustomerId' => old('customer_id', $selectedCustomerId),
            'selectedInvoiceId' => $selectedInvoiceId,
            'defaultIdempotencyKey' => (string) Str::uuid7(),
            'today' => $today,
        ]);
    }

    public function store(StorePaymentRequest $request, RecordPayment $recordPayment): RedirectResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.create'), 403);

        try {
            $result = $recordPayment->handle(new RecordPaymentInput(
                organizationId: $organizationId,
                customerId: (string) $request->validated('customer_id'),
                paymentDate: (string) $request->validated('payment_date'),
                methodCode: (string) $request->validated('method_code'),
                amount: $request->resolvedAmount(),
                currency: $request->resolvedCurrency(),
                reference: $request->validated('reference'),
                idempotencyKey: (string) $request->validated('idempotency_key'),
                notes: $request->validated('notes'),
                actorUserId: $userId,
                allocations: $request->resolvedAllocations(),
            ));
        } catch (BillingException $exception) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['payment' => $exception->getMessage()]);
        }

        $message = $result->replayed
            ? __('billing::billing.payments.replayed_notice')
            : __('billing::billing.payments.recorded_success', [
                'amount' => Money::format($result->payment->amount, $result->payment->currency),
            ]);

        return redirect()
            ->route('billing.payments.show', $result->payment->id)
            ->with($result->replayed ? 'notice' : 'status', $message);
    }

    public function show(Request $request, string $payment): View
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.read'), 403);

        $model = BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->where('id', $payment)
            ->with(['method', 'allocations.invoice'])
            ->first();

        abort_if($model === null, 404);

        $summary = $this->paymentQuery->toSummary($model);
        $alreadyAllocatedInvoiceIds = array_map(
            static fn ($a): string => $a->invoiceId,
            $summary->allocations,
        );

        $eligibleInvoices = [];
        if ($summary->unallocatedAmount > 0) {
            $eligibleInvoices = BillingInvoice::query()
                ->where('organization_id', $organizationId)
                ->where('customer_id', $summary->customerId)
                ->where('currency', $summary->currency)
                ->whereIn('status', ['issued', 'partially_paid'])
                ->where('balance_amount', '>', 0)
                ->when($alreadyAllocatedInvoiceIds !== [], static function ($q) use ($alreadyAllocatedInvoiceIds): void {
                    $q->whereNotIn('id', $alreadyAllocatedInvoiceIds);
                })
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('due_date')
                ->orderBy('invoice_number')
                ->get();
        }

        return view('billing::payments.show', [
            'payment' => $model,
            'summary' => $summary,
            'eligibleInvoices' => $eligibleInvoices,
            'canCreate' => $this->gate->allows($userId, $organizationId, 'billing.payment.create'),
        ]);
    }

    public function allocate(
        AllocatePaymentRequest $request,
        string $payment,
        AllocatePayment $allocatePayment,
    ): RedirectResponse {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.create'), 403);

        $model = BillingPayment::query()
            ->where('organization_id', $organizationId)
            ->where('id', $payment)
            ->first();

        abort_if($model === null, 404);

        try {
            $allocations = $request->resolvedAllocations((string) $model->currency);
            $updated = $allocatePayment->handle(
                organizationId: $organizationId,
                paymentId: (string) $model->id,
                allocations: $allocations,
                actorUserId: $userId,
            );
        } catch (BillingException $exception) {
            return redirect()
                ->back()
                ->withInput()
                ->withErrors(['allocation' => $exception->getMessage()]);
        }

        $newlyAllocated = array_sum(array_column($allocations, 'amount'));

        return redirect()
            ->route('billing.payments.show', $updated->id)
            ->with('status', __('billing::billing.payments.allocated_success', [
                'amount' => Money::format($newlyAllocated, $updated->currency),
            ]));
    }
}

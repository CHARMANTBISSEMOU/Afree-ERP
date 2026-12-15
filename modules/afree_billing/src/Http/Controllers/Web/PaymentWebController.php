<?php

declare(strict_types=1);

namespace Afree\Billing\Http\Controllers\Web;

use Afree\Billing\Application\Payment\AllocatePayment;
use Afree\Billing\Application\Payment\CsvExporter;
use Afree\Billing\Application\Payment\RecordPayment;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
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

        ['query' => $query, 'filters' => $filters] = $this->buildFilteredQuery($request, $organizationId);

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
            'canReadInvoices' => $this->gate->allows($userId, $organizationId, 'billing.invoice.read'),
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
            'filters' => $filters,
        ]);
    }

    public function exportCsv(Request $request): Response
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.read'), 403);

        ['query' => $query] = $this->buildFilteredQuery($request, $organizationId);

        $summaries = $query
            ->orderByDesc('payment_date')
            ->orderByDesc('created_at')
            ->limit(1000)
            ->get()
            ->map(fn (BillingPayment $payment) => $this->paymentQuery->toSummary($payment))
            ->all();

        return CsvExporter::exportPayments($summaries);
    }

    public function create(Request $request, PartnerSearch $partnerSearch): View
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.create'), 403);

        $methods = RecordPayment::ensureDefaultMethods($organizationId);
        $openInvoices = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->whereIn('status', ['issued', 'partially_paid', 'partially_credited'])
            ->withSum('allocations', 'amount')
            ->withSum(['creditNotes as credit_notes_sum_amount' => static fn ($q) => $q->where('status', 'issued')], 'amount')
            ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC')
            ->orderBy('due_date')
            ->orderBy('number')
            ->get()
            ->filter(static fn (BillingInvoice $inv): bool => $inv->computedBalanceAmount() > 0)
            ->values();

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
                    'reference' => '',
                    'name' => (string) ($invoice->customer_name ?? 'Client'),
                ];
            }
        }
        uasort($customerOptions, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        $today = now()->toDateString();
        $defaultCurrency = (string) config('billing.default_currency', 'XAF');
        $requestedInvoiceNumber = trim((string) $request->query('invoice_number', ''));
        $selectedInvoiceId = trim((string) $request->query('invoice_id', ''));
        $selectedCustomerId = trim((string) $request->query('customer_id', ''));
        $selectedCurrency = $defaultCurrency;
        $prefilledAmount = '';
        $loadedInvoice = null;
        $lookupError = null;

        if ($requestedInvoiceNumber !== '') {
            $resolved = $this->resolveInvoiceByNumber($organizationId, $requestedInvoiceNumber, $today);
            if ($resolved['ok'] && is_array($resolved['payload'])) {
                $loadedInvoice = $resolved['payload'];
                $selectedInvoiceId = $loadedInvoice['id'];
                $selectedCustomerId = $loadedInvoice['customer_id'];
                $selectedCurrency = $loadedInvoice['currency'];
                $prefilledAmount = $loadedInvoice['balance_input'];
            } else {
                $lookupError = $resolved['message'];
            }
        } elseif ($selectedInvoiceId !== '') {
            $matched = $openInvoices->firstWhere('id', $selectedInvoiceId);
            if ($matched !== null) {
                $loadedInvoice = $this->formatInvoicePayload($matched, $today);
                $selectedCustomerId = $loadedInvoice['customer_id'];
                $selectedCurrency = $loadedInvoice['currency'];
                $prefilledAmount = $loadedInvoice['balance_input'];
            }
        }

        if ($selectedCustomerId === '' && $openInvoices->isNotEmpty()) {
            $selectedCustomerId = (string) $openInvoices->first()->customer_id;
        }

        $invoicesPayload = $openInvoices
            ->map(fn (BillingInvoice $invoice): array => $this->formatInvoicePayload($invoice, $today))
            ->values()
            ->all();

        return view('billing::payments.create', [
            'methods' => $methods,
            'customers' => array_values($customerOptions),
            'invoices' => $invoicesPayload,
            'currencies' => Money::currencies(),
            'defaultCurrency' => $defaultCurrency,
            'canReadInvoices' => $this->gate->allows($userId, $organizationId, 'billing.invoice.read'),
            'selectedCustomerId' => (string) old('customer_id', $selectedCustomerId),
            'selectedCurrency' => (string) old('currency', $selectedCurrency),
            'selectedInvoiceId' => $selectedInvoiceId,
            'prefilledAmount' => (string) old('amount', $prefilledAmount),
            'loadedInvoice' => $loadedInvoice,
            'requestedInvoiceNumber' => $requestedInvoiceNumber,
            'lookupError' => $lookupError,
            'defaultIdempotencyKey' => (string) Str::uuid7(),
            'today' => $today,
        ]);
    }

    public function lookupInvoice(Request $request): JsonResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.create'), 403);

        $resolved = $this->resolveInvoiceByNumber(
            organizationId: $organizationId,
            rawNumber: (string) $request->query('number', ''),
            today: now()->toDateString(),
        );

        if (! $resolved['ok']) {
            return response()->json([
                'ok' => false,
                'code' => $resolved['code'],
                'message' => $resolved['message'],
            ], $resolved['status']);
        }

        return response()->json([
            'ok' => true,
            'invoice' => $resolved['payload'],
        ], 200);
    }

    public function store(StorePaymentRequest $request, RecordPayment $recordPayment): RedirectResponse
    {
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, 'billing.payment.create'), 403);

        try {
            $result = $recordPayment->handle(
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
            );
        } catch (BillingException $exception) {
            return redirect()->back()->withInput()->withErrors(['payment' => $exception->getMessage()]);
        }

        $payment = $result['payment'];
        $message = $result['replayed']
            ? 'Demande déjà traitée : le paiement existant a été restitué sans doublon.'
            : 'Le paiement de '.Money::format($payment->amount, $payment->currency).' a bien été enregistré.';

        return redirect()
            ->route('billing.payments.show', $payment->id)
            ->with($result['replayed'] ? 'notice' : 'status', $message);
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
        $alreadyAllocatedInvoiceIds = array_map(static fn ($a): string => $a->invoiceId, $summary->allocations);

        $eligibleInvoices = collect();
        if ($summary->unallocatedAmount > 0) {
            $eligibleInvoices = BillingInvoice::query()
                ->where('organization_id', $organizationId)
                ->where('customer_id', $summary->customerId)
                ->where('currency', $summary->currency)
                ->whereIn('status', ['issued', 'partially_paid', 'partially_credited'])
                ->withSum('allocations', 'amount')
                ->withSum(['creditNotes as credit_notes_sum_amount' => static fn ($q) => $q->where('status', 'issued')], 'amount')
                ->when($alreadyAllocatedInvoiceIds !== [], static function ($q) use ($alreadyAllocatedInvoiceIds): void {
                    $q->whereNotIn('id', $alreadyAllocatedInvoiceIds);
                })
                ->orderByRaw('CASE WHEN due_date IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('due_date')
                ->orderBy('number')
                ->get()
                ->filter(static fn (BillingInvoice $inv): bool => $inv->computedBalanceAmount() > 0)
                ->values();
        }

        return view('billing::payments.show', [
            'payment' => $model,
            'summary' => $summary,
            'eligibleInvoices' => $eligibleInvoices,
            'canCreate' => $this->gate->allows($userId, $organizationId, 'billing.payment.create'),
            'canReadInvoices' => $this->gate->allows($userId, $organizationId, 'billing.invoice.read'),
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
            return redirect()->back()->withInput()->withErrors(['allocation' => $exception->getMessage()]);
        }

        $newlyAllocated = array_sum(array_column($allocations, 'amount'));

        return redirect()
            ->route('billing.payments.show', $updated->id)
            ->with('status', 'L’imputation de '.Money::format($newlyAllocated, $updated->currency).' a bien été enregistrée.');
    }

    /**
     * Recherche une facture payable par son numéro dans l'entreprise courante.
     *
     * @return array{ok: bool, status: int, code: string, message: ?string, invoice: ?BillingInvoice, payload: ?array<string, mixed>}
     */
    private function resolveInvoiceByNumber(string $organizationId, string $rawNumber, string $today): array
    {
        $number = trim($rawNumber);
        if ($number === '') {
            return [
                'ok' => false,
                'status' => 422,
                'code' => 'EMPTY_NUMBER',
                'message' => 'Veuillez saisir un numéro de facture (ex. FAC-2026-0001).',
                'invoice' => null,
                'payload' => null,
            ];
        }

        $invoice = BillingInvoice::query()
            ->where('organization_id', $organizationId)
            ->whereNotNull('number')
            ->whereRaw('LOWER(number) = ?', [mb_strtolower($number)])
            ->withSum('allocations', 'amount')
            ->withSum(['creditNotes as credit_notes_sum_amount' => static fn ($q) => $q->where('status', 'issued')], 'amount')
            ->first();

        if ($invoice === null) {
            return [
                'ok' => false,
                'status' => 404,
                'code' => 'INVOICE_NOT_FOUND',
                'message' => "Aucune facture trouvée avec le numéro « {$number} » dans cette entreprise.",
                'invoice' => null,
                'payload' => null,
            ];
        }

        if ($invoice->status === 'draft') {
            return [
                'ok' => false,
                'status' => 422,
                'code' => 'INVOICE_DRAFT',
                'message' => "La facture {$invoice->number} est encore en brouillon : émettez-la d’abord avant d’enregistrer un paiement.",
                'invoice' => null,
                'payload' => null,
            ];
        }

        if ($invoice->status === 'cancelled') {
            return [
                'ok' => false,
                'status' => 422,
                'code' => 'INVOICE_CANCELLED',
                'message' => "La facture {$invoice->number} est annulée et ne peut pas recevoir de paiement.",
                'invoice' => null,
                'payload' => null,
            ];
        }

        $balance = $invoice->computedBalanceAmount();
        if (in_array($invoice->status, ['paid', 'credited', 'settled'], true) || $balance <= 0) {
            return [
                'ok' => false,
                'status' => 422,
                'code' => 'INVOICE_ALREADY_SETTLED',
                'message' => "La facture {$invoice->number} est déjà entièrement soldée (solde restant dû : ".Money::format(0, (string) $invoice->currency).').',
                'invoice' => null,
                'payload' => null,
            ];
        }

        return [
            'ok' => true,
            'status' => 200,
            'code' => 'OK',
            'message' => null,
            'invoice' => $invoice,
            'payload' => $this->formatInvoicePayload($invoice, $today),
        ];
    }

    /**
     * Formate une facture ouverte pour l'écran et la réponse JSON de chargement par numéro.
     *
     * @return array<string, mixed>
     */
    private function formatInvoicePayload(BillingInvoice $invoice, string $today): array
    {
        $dueDate = $invoice->due_date?->format('Y-m-d');
        $issueDate = $invoice->issue_date?->format('Y-m-d');
        $paid = $invoice->computedPaidAmount();
        $credited = $invoice->computedCreditedAmount();
        $balance = $invoice->computedBalanceAmount();
        $currency = (string) $invoice->currency;

        return [
            'id' => (string) $invoice->id,
            'invoice_number' => (string) ($invoice->number ?? $invoice->id),
            'customer_id' => (string) $invoice->customer_id,
            'customer_name' => (string) ($invoice->customer_name ?? 'Client'),
            'currency' => $currency,
            'status' => (string) $invoice->status,
            'issue_date' => $issueDate,
            'due_date' => $dueDate,
            'total_amount' => (int) $invoice->total_amount,
            'paid_amount' => $paid,
            'credited_amount' => $credited,
            'balance_amount' => $balance,
            'is_overdue' => $dueDate !== null && $dueDate < $today && $balance > 0,
            'precision' => Money::precision($currency),
            'symbol' => Money::symbol($currency),
            'balance_formatted' => Money::format($balance, $currency),
            'total_formatted' => Money::format((int) $invoice->total_amount, $currency),
            'paid_formatted' => Money::format($paid, $currency),
            'credited_formatted' => Money::format($credited, $currency),
            'balance_input' => Money::toDecimalString($balance, $currency),
        ];
    }

    /**
     * @return array{query: Builder<BillingPayment>, filters: array{q: string, customer_id: string, method: string, allocation_state: string}}
     */
    private function buildFilteredQuery(Request $request, string $organizationId): array
    {
        $search = trim((string) $request->query('q', ''));
        $customerFilter = trim((string) $request->query('customer_id', ''));
        $methodFilter = trim((string) $request->query('method', ''));
        $allocationState = trim((string) $request->query('allocation_state', 'all'));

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
                        $inv->whereRaw('LOWER(COALESCE(number, \'\')) LIKE ?', [$like]);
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

        return [
            'query' => $query,
            'filters' => [
                'q' => $search,
                'customer_id' => $customerFilter,
                'method' => $methodFilter,
                'allocation_state' => $allocationState,
            ],
        ];
    }
}

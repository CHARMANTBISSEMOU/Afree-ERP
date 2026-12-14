<?php

declare(strict_types=1);

namespace Afree\Sales\Http\Controllers;

use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Sales\Application\QuoteService;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Domain\Quote\QuoteLineException;
use Afree\Sales\Http\Requests\QuoteContentRequest;
use Afree\Sales\Http\Resources\QuoteResource;
use DateTimeImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * API des devis. Les droits sont posés sur les routes (403). Introuvable ou autre entreprise = 404,
 * état incompatible = 409, données invalides = 422.
 */
final class QuoteApiController
{
    public function __construct(private readonly QuoteService $quotes) {}

    public function index(Request $request): JsonResponse
    {
        $f = $request->validate([
            'status' => ['nullable', 'in:draft,sent,accepted,refused,expired'],
            'customer_id' => ['nullable', 'uuid'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = DB::table('sales_quotes')
            ->where('organization_id', $this->org($request))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['customer_id'] ?? null, fn ($q, $v) => $q->where('customer_id', $v))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('issued_on', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('issued_on', '<=', $v))
            ->orderByDesc('issued_on')->orderByDesc('number')
            ->paginate((int) ($f['per_page'] ?? 25));

        return response()->json([
            'data' => array_map(fn ($r) => [
                'id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'customer_id' => $r->customer_id,
                'customer_name' => $r->customer_name, 'issued_on' => substr((string) $r->issued_on, 0, 10),
                'valid_until' => substr((string) $r->valid_until, 0, 10), 'currency' => $r->currency,
                'total_excl_tax' => $this->dec($r->subtotal), 'total_tax' => $this->dec($r->tax_total), 'total_incl_tax' => $this->dec($r->total),
            ], $page->items()),
            'meta' => ['page' => $page->currentPage(), 'perPage' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return $this->run(fn () => response()->json(['data' => QuoteResource::make($this->quotes->get($this->org($request), $id))]));
    }

    public function store(QuoteContentRequest $request): JsonResponse
    {
        return $this->run(function () use ($request) {
            $quote = $this->quotes->create(
                $this->org($request), (string) $request->validated('customer_id'),
                new DateTimeImmutable((string) $request->validated('issued_on')),
                new DateTimeImmutable((string) $request->validated('valid_until')),
                $request->lineInputs(), $request->validated('notes'),
            );

            return response()->json(['data' => QuoteResource::make($quote)], 201);
        });
    }

    public function update(QuoteContentRequest $request, string $id): JsonResponse
    {
        return $this->run(function () use ($request, $id) {
            $quote = $this->quotes->updateDraft(
                $this->org($request), $id,
                new DateTimeImmutable((string) $request->validated('issued_on')),
                new DateTimeImmutable((string) $request->validated('valid_until')),
                $request->lineInputs(), $request->validated('notes'),
            );

            return response()->json(['data' => QuoteResource::make($quote)]);
        });
    }

    public function send(Request $request, string $id): JsonResponse
    {
        return $this->run(fn () => response()->json(['data' => QuoteResource::make($this->quotes->send($this->org($request), $id, new DateTimeImmutable()))]));
    }

    public function accept(Request $request, string $id): JsonResponse
    {
        return $this->run(function () use ($request, $id) {
            $correlation = (string) ($request->header('X-Correlation-Id') ?: Str::uuid7());
            $quote = DB::transaction(fn () => $this->quotes->accept($this->org($request), $id, $correlation, new DateTimeImmutable()));

            return response()->json(['data' => QuoteResource::make($quote)]);
        });
    }

    public function reject(Request $request, string $id): JsonResponse
    {
        return $this->run(fn () => response()->json(['data' => QuoteResource::make($this->quotes->refuse($this->org($request), $id, new DateTimeImmutable()))]));
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }

    private function dec(mixed $v): string
    {
        return number_format((float) $v, 4, '.', '');
    }

    private function run(callable $action): JsonResponse
    {
        try {
            return $action();
        } catch (SalesException $e) {
            return response()->json(['error' => $e->errorCode, 'message' => $e->getMessage()], $e->errorCode === 'sales.not_found' ? 404 : 409);
        } catch (PartnerNotFound|PartnerArchived|QuoteLineException|InvalidArgumentException $e) {
            return response()->json(['error' => 'sales.invalid', 'message' => $e->getMessage()], 422);
        }
    }
}

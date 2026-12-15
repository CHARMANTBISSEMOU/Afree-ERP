<?php

declare(strict_types=1);

namespace Afree\Sales\Http\Controllers;

use Afree\Base\Tenancy\OrganizationContext;
use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Partners\Contracts\Exceptions\PartnerArchived;
use Afree\Partners\Contracts\Exceptions\PartnerNotFound;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Afree\Sales\Application\QuoteService;
use Afree\Sales\Contracts\Exceptions\SalesException;
use Afree\Sales\Domain\Quote\Quote;
use Afree\Sales\Domain\Quote\QuoteLineException;
use Afree\Sales\Domain\Quote\QuoteStatus;
use DateTimeImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Écrans Ventes > Devis. Les droits sont posés sur les routes ; ici on ne fait que présenter. */
final class QuoteScreenController
{
    public function __construct(
        private readonly QuoteService $quotes,
        private readonly ProductQuery $products,
        private readonly OrganizationContext $context,
    ) {}

    public function index(Request $request): View
    {
        $f = $request->validate([
            'status' => ['nullable', 'in:draft,sent,accepted,refused,expired'],
            'customer' => ['nullable', 'string', 'max:120'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $quotes = DB::table('sales_quotes')
            ->where('organization_id', $this->org($request))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['customer'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('customer_name', 'like', '%'.$v.'%')->orWhere('customer_reference', 'like', '%'.$v.'%')))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where('issued_on', '>=', $v))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where('issued_on', '<=', $v))
            ->orderByDesc('issued_on')->orderByDesc('number')
            ->paginate(20)->withQueryString();

        return view('sales::quotes.index', ['quotes' => $quotes, 'can' => $this->can($request)]);
    }

    /** Recherche d'articles actifs du Catalogue (liste déroulante du formulaire). */
    public function searchProducts(Request $request): \Illuminate\Http\JsonResponse
    {
        $term = $request->string('search')->limit(120)->value();
        $found = $this->products->searchActive($this->org($request), $term, 100);

        return response()->json(['data' => array_map(static fn ($p): array => [
            'id' => $p->id, 'sku' => $p->sku, 'name' => $p->name, 'type' => $p->type,
        ], $found)]);
    }

    public function create(Request $request): View
    {
        return view('sales::quotes.form', $this->formData($request, null, old('lines', [])));
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->guard($request, function () use ($request) {
            $d = $this->validated($request, true);
            $quote = $this->quotes->create($this->org($request), $d['customer_id'], $d['issued_on'], $d['valid_until'], $d['lines'], $d['notes']);

            return redirect()->route('sales.quotes.show', $quote->id)->with('status', __('sales::quotes.flash.created'));
        });
    }

    public function show(Request $request, string $id): View
    {
        return view('sales::quotes.show', ['quote' => $this->load($request, $id), 'can' => $this->can($request)]);
    }

    public function print(Request $request, string $id): View
    {
        return view('sales::quotes.print', ['quote' => $this->load($request, $id)]);
    }

    public function edit(Request $request, string $id): View|RedirectResponse
    {
        $quote = $this->load($request, $id);
        if ($quote->status() !== QuoteStatus::Draft) {
            return redirect()->route('sales.quotes.show', $id)->withErrors(['devis' => __('sales::quotes.errors.not_editable')]);
        }
        $rows = old('lines') ? $this->rows(old('lines')) : array_map(fn ($l) => ['product_id' => $l->productId, 'sku' => '', 'quantity' => $l->quantity, 'discount_percent' => $l->discountPercent], $quote->lines());

        return view('sales::quotes.form', $this->formData($request, $quote, $rows));
    }

    public function update(Request $request, string $id): RedirectResponse
    {
        return $this->guard($request, function () use ($request, $id) {
            $d = $this->validated($request, false);
            $this->quotes->updateDraft($this->org($request), $id, $d['issued_on'], $d['valid_until'], $d['lines'], $d['notes']);

            return redirect()->route('sales.quotes.show', $id)->with('status', __('sales::quotes.flash.updated'));
        });
    }

    public function send(Request $request, string $id): RedirectResponse
    {
        return $this->guard($request, function () use ($request, $id) {
            $this->quotes->send($this->org($request), $id, new DateTimeImmutable());

            return redirect()->route('sales.quotes.show', $id)->with('status', __('sales::quotes.flash.sent'));
        });
    }

    public function accept(Request $request, string $id): RedirectResponse
    {
        return $this->guard($request, function () use ($request, $id) {
            if ($this->load($request, $id)->status() === QuoteStatus::Accepted) {
                return redirect()->route('sales.quotes.show', $id)->with('status', __('sales::quotes.flash.accepted'));
            }
            DB::transaction(fn () => $this->quotes->accept($this->org($request), $id, (string) Str::uuid7(), new DateTimeImmutable()));

            return redirect()->route('sales.quotes.show', $id)->with('status', __('sales::quotes.flash.accepted'));
        });
    }

    public function reject(Request $request, string $id): RedirectResponse
    {
        return $this->guard($request, function () use ($request, $id) {
            $this->quotes->refuse($this->org($request), $id, new DateTimeImmutable());

            return redirect()->route('sales.quotes.show', $id)->with('status', __('sales::quotes.flash.refused'));
        });
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function formData(Request $request, ?Quote $quote, array $rows): array
    {
        $org = $this->org($request);
        $termCustomer = trim((string) $request->query('client', ''));
        $termProduct = trim((string) $request->query('article', ''));
        $customers = $quote === null
            ? app(PartnerSearch::class)->search($org, $termCustomer, 'customer', 60)
            : [];
        $products = [];
        foreach ($this->products->searchActive($org, $termProduct, 100) as $p) {
            $products[$p->id] = $p;
        }
        // Les articles déjà choisis restent dans la liste, même s'ils ne correspondent pas à la recherche.
        foreach ($rows as $row) {
            $id = $row['product_id'] ?? null;
            if (is_string($id) && Str::isUuid($id) && ! isset($products[$id])) {
                $found = $this->products->findActive($org, $id);
                if ($found !== null) {
                    $products[$id] = $found;
                }
            }
        }

        return [
            'quote' => $quote,
            'rows' => $this->rows($rows),
            'customers' => $customers,
            'products' => array_values($products),
            'termCustomer' => $termCustomer,
            'termProduct' => $termProduct,
            'can' => $this->can($request),
        ];
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }

    private function load(Request $request, string $id): Quote
    {
        try {
            return $this->quotes->get($this->org($request), $id);
        } catch (SalesException) {
            abort(404);
        }
    }

    /** @return array<string, bool> boutons à afficher (le serveur revérifie via les routes) */
    private function can(Request $request): array
    {
        $uid = (int) $request->user()->id;
        $org = $this->org($request);
        $out = [];
        foreach (['create', 'update', 'send', 'accept', 'reject'] as $r) {
            $out[$r] = $this->context->permits($uid, $org, 'sales.quote.'.$r);
        }
        $out['order'] = $this->context->permits($uid, $org, 'sales.order.create');

        return $out;
    }

    /** @return array{customer_id: string, issued_on: DateTimeImmutable, valid_until: DateTimeImmutable, notes: ?string, lines: list<array<string, string>>} */
    private function validated(Request $request, bool $creating): array
    {
        $v = $request->validate([
            'customer_id' => [$creating ? 'required' : 'nullable', 'uuid'],
            'issued_on' => ['nullable', 'date_format:Y-m-d'],
            'valid_until' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.($request->input('issued_on') ? 'issued_on' : 'today')],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.product_id' => ['nullable', 'uuid'],
            'lines.*.sku' => ['nullable', 'string', 'max:64'],
            'lines.*.quantity' => ['nullable', 'regex:/^\d+(\.\d{1,3})?$/'],
            'lines.*.discount_percent' => ['nullable', 'regex:/^\d{1,3}(\.\d{1,2})?$/'],
        ]);
        $lines = [];
        foreach ($v['lines'] as $row) {
            $productId = $row['product_id'] ?? null;
            if (blank($productId) && blank($row['sku'] ?? null)) {
                continue; // ligne vide ignorée
            }
            if (blank($productId)) {
                $product = $this->products->findActiveBySku($this->org($request), trim((string) $row['sku']));
                if ($product === null) {
                    throw new InvalidArgumentException(__('sales::quotes.errors.unknown_sku', ['sku' => $row['sku']]));
                }
                $productId = $product->id;
            }
            $line = ['product_id' => (string) $productId, 'quantity' => (string) ($row['quantity'] ?: '1')];
            if (filled($row['discount_percent'] ?? null)) {
                $line['discount_percent'] = (string) $row['discount_percent'];
            }
            $lines[] = $line;
        }
        if ($lines === []) {
            throw new InvalidArgumentException(__('sales::quotes.errors.no_lines'));
        }

        return [
            'customer_id' => $creating ? (string) ($v['customer_id'] ?? '') : '',
            'issued_on' => new DateTimeImmutable($v['issued_on'] ?? 'today'),
            'valid_until' => new DateTimeImmutable($v['valid_until']),
            'notes' => $v['notes'] ?? null,
            'lines' => $lines,
        ];
    }

    /** @param array<int, array<string, mixed>> $rows */
    private function rows(array $rows): array
    {
        $rows = array_values($rows);
        while (count($rows) < 5) {
            $rows[] = ['product_id' => '', 'sku' => '', 'quantity' => '', 'discount_percent' => ''];
        }

        return $rows;
    }

    private function guard(Request $request, callable $action): RedirectResponse
    {
        try {
            return $action();
        } catch (SalesException $e) {
            abort_if($e->errorCode === 'sales.not_found', 404);

            return back()->withInput()->withErrors(['devis' => $e->getMessage()]);
        } catch (PartnerNotFound|PartnerArchived|QuoteLineException|InvalidArgumentException $e) {
            return back()->withInput()->withErrors(['devis' => $e instanceof InvalidArgumentException || $e instanceof QuoteLineException ? $e->getMessage() : __('sales::quotes.errors.customer')]);
        }
    }
}

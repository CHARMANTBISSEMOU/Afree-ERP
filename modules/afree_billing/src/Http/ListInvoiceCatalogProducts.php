<?php

declare(strict_types=1);

namespace Afree\Billing\Http;

use Afree\Billing\Application\CounterCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class ListInvoiceCatalogProducts
{
    public function __invoke(Request $request, CounterCatalog $catalog): JsonResponse
    {
        $org = $request->attributes->get('organization_id');
        abort_unless(is_string($org), 403);
        abort_unless($catalog->isActive($org), 404, 'Le Catalogue n’est pas actif.');
        $data = $request->validate([
            'category' => ['nullable', 'string', static function (string $attribute, mixed $value, \Closure $fail): void {
                if (! in_array($value, ['all', 'uncategorized'], true) && ! Str::isUuid($value)) {
                    $fail('La catégorie sélectionnée est invalide.');
                }
            }],
            'search' => ['nullable', 'string', 'max:80'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $category = $data['category'] ?? null;

        return response()->json($catalog->list(
            $org, $category === 'all' ? null : $category, trim($data['search'] ?? ''), (int) ($data['page'] ?? 1),
        ), headers: ['Cache-Control' => 'private, no-store']);
    }
}

<?php

declare(strict_types=1);

namespace Afree\Catalog\Http\Controllers;

use Afree\Catalog\CatalogHttp;
use Afree\Catalog\Contracts\Events\ProductCreated;
use Afree\Catalog\Domain\Decimal;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class CatalogCsvController extends CatalogHttp
{
    private const COLUMNS = ['sku', 'name', 'type', 'unit_code', 'category', 'barcode', 'description', 'standard_price', 'currency', 'tax'];
    private const ROW_LIMIT = 200;
    private const DANGEROUS = "/^(?:[\\p{Z}\\s\\x{FEFF}]*[=+@\\-]|[\\t\\r\\n])/u";

    public function index(Request $request)
    {
        $this->requireImport($request);

        return $this->page($request, 'products.csv', [
            'section' => $this->section($request),
            'preview' => null,
        ]);
    }

    public function template(Request $request): StreamedResponse
    {
        $this->requireImport($request);
        $section = $this->section($request);
        $unit = $this->table($request, 'units')->orderBy('code')->value('code');

        return $this->download(
            'modele-catalogue-'.$section.'.csv',
            [$section === 'services'
                ? ['SERVICE-EXEMPLE', 'Prestation exemple', 'service', $unit, '', '', '', '1500.00', 'XAF', '']
                : ['ARTICLE-EXEMPLE', 'Article exemple', 'stockable', $unit, '', '', '', '1000.00', 'XAF', '']],
        );
    }

    public function export(Request $request): StreamedResponse
    {
        $this->require($request, 'product.read');
        $section = $this->section($request);
        $units = $this->table($request, 'units')->pluck('code', 'id');
        $categories = $this->table($request, 'categories')->pluck('name', 'id');
        $taxes = $this->table($request, 'tax_rates')->pluck('name', 'id');
        $items = $this->table($request, 'products')
            ->whereNull('archived_at')
            ->where('type', $section === 'services' ? '=' : '!=', 'service')
            ->lazyById(200)
            ->map(static fn (object $row): array => [
                $row->sku, $row->name, $row->type, $units[$row->unit_id] ?? '',
                $categories[$row->category_id] ?? '', $row->barcode, $row->description,
                Decimal::format((string) $row->standard_price, 2), $row->currency,
                $taxes[$row->tax_rate_id] ?? '',
            ]);

        return $this->download('catalogue-'.$section.'.csv', $items);
    }

    public function preview(Request $request)
    {
        $this->requireImport($request);
        $section = $this->section($request);
        $key = $this->previewKey($request);
        $request->session()->forget($key);
        $request->validate(['csv' => ['required', 'file', 'max:256']]);
        $content = $request->file('csv')->get();
        $rows = $this->read($content === false ? '' : $content);
        $preview = [];
        $seenSku = [];
        $seenBarcode = [];
        $hasError = false;

        foreach ($rows as $line => $row) {
            try {
                $attributes = $this->attributes($request, $row);
                $sku = $attributes['sku'];
                $barcode = $attributes['barcode'] ?? null;
                if (isset($seenSku[$sku]) || ($barcode !== null && isset($seenBarcode[$barcode]))) {
                    throw ValidationException::withMessages(['csv' => 'Référence ou code-barres en double dans ce fichier.']);
                }
                $seenSku[$sku] = true;
                if ($barcode !== null) {
                    $seenBarcode[$barcode] = true;
                }
                $preview[] = ['line' => $line, 'row' => $row, 'errors' => []];
            } catch (ValidationException $exception) {
                $preview[] = ['line' => $line, 'row' => $row, 'errors' => array_merge(...array_values($exception->errors()))];
                $hasError = true;
            }
        }

        $token = null;
        if (!$hasError) {
            $token = Str::random(48);
            $request->session()->put($key, [
                'token' => $token,
                'rows' => $rows,
                'until' => now()->addMinutes(15)->timestamp,
            ]);
        }

        return $this->page($request, 'products.csv', compact('section', 'preview', 'token'));
    }

    public function confirm(Request $request)
    {
        $this->requireImport($request);
        $request->validate(['preview_token' => ['required', 'string', 'size:48']]);
        $key = $this->previewKey($request);
        $saved = $request->session()->get($key);
        abort_unless(is_array($saved) && $saved['until'] >= now()->timestamp
            && hash_equals($saved['token'], $request->input('preview_token')), 409,
            'Cet aperçu a expiré ou a déjà été utilisé. Analysez de nouveau le fichier.');

        $request->session()->forget($key);
        try {
            DB::transaction(function () use ($request, $saved): void {
                foreach ($saved['rows'] as $line => $row) {
                    try {
                        $fields = $this->attributes($request, $row);
                        $id = (string) Str::uuid();
                        $this->insertProduct($request, $id, $fields);
                        event(new ProductCreated($this->org($request), $id));
                    } catch (ValidationException $exception) {
                        throw ValidationException::withMessages([
                            'csv' => 'Ligne '.$line.' : '.implode(' ', array_merge(...array_values($exception->errors()))),
                        ]);
                    }
                }
            }, 3);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'csv' => 'Une référence ou un code-barres a déjà été utilisé. Aucun article importé. Analysez de nouveau le fichier.',
            ]);
        }

        return redirect()->route('catalog.'.$this->section($request).'.index')
            ->with('catalog_notice', count($saved['rows']).' fiche(s) importée(s).');
    }

    private function requireImport(Request $request): void
    {
        $this->require($request, 'product.read');
        $this->require($request, 'product.create');
        $this->require($request, 'price.update');
    }

    private function section(Request $request): string
    {
        return $request->route('section');
    }

    private function previewKey(Request $request): string
    {
        return 'catalog-csv.'.$this->org($request).'.'.$request->user()->id.'.'.$this->section($request);
    }

    private function attributes(Request $request, array $row): array
    {
        $section = $this->section($request);
        $type = $row['type'];
        if (($section === 'services') !== ($type === 'service')) {
            throw ValidationException::withMessages(['type' => 'Ce type ne correspond pas à la rubrique Produits ou Services sélectionnée.']);
        }
        $unitId = $this->reference($request, 'units', 'code', $row['unit_code'], 'Code unité', true);
        $categoryId = $this->reference($request, 'categories', 'name', $row['category'], 'Catégorie');
        $taxId = $this->reference($request, 'tax_rates', 'name', $row['tax'], 'Taxe');
        $data = [
            'sku' => $row['sku'],
            'name' => $row['name'],
            'type' => $type,
            'unit_id' => $unitId,
            'description' => $row['description'] === '' ? null : $row['description'],
            'category_id' => $categoryId,
            'barcode' => $row['barcode'] === '' ? null : $row['barcode'],
            'tax_rate_id' => $taxId,
        ];
        if ($row['standard_price'] !== '') {
            $data['standard_price'] = str_replace(',', '.', $row['standard_price']);
        }
        if ($row['currency'] !== '') {
            $data['currency'] = Str::upper($row['currency']);
        }

        return $this->productFields($request->duplicate([], $data), null, false);
    }

    private function reference(Request $request, string $table, string $column, string $value, string $label, bool $required = false): ?string
    {
        if ($value === '' && !$required) {
            return null;
        }
        $id = $this->table($request, $table)->where($column, $value)->value('id');
        if ($id === null) {
            throw ValidationException::withMessages(['csv' => $label.' introuvable dans ce Catalogue : '.$value.'.']);
        }

        return $id;
    }

    /** @return array<int, array<string, string>> */
    private function read(string $content): array
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (!mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0")) {
            throw ValidationException::withMessages(['csv' => 'Le fichier doit être un CSV encodé en UTF-8.']);
        }
        $file = fopen('php://temp', 'w+');
        try {
            fwrite($file, $content);
            rewind($file);
            $header = fgetcsv($file, null, ';', '"', '');
            $separator = ';';
            if ($header !== false && count($header) === 1) {
                rewind($file);
                $separator = ',';
                $header = fgetcsv($file, null, $separator, '"', '');
            }
            $header = array_map(static fn (?string $column): string => strtolower(trim((string) $column)), $header ?: []);
            if (count($header) !== count(self::COLUMNS) || array_diff(self::COLUMNS, $header) !== []) {
                throw ValidationException::withMessages(['csv' => 'En-têtes non reconnus. Téléchargez le modèle CSV pour cette rubrique.']);
            }
            $rows = [];
            for ($line = 2; ($cells = fgetcsv($file, null, $separator, '"', '')) !== false; $line++) {
                if ($cells === [null]) {
                    continue;
                }
                if (count($cells) !== count($header) || count($rows) >= self::ROW_LIMIT) {
                    throw ValidationException::withMessages(['csv' => 'Ligne '.$line.' : nombre de colonnes incorrect ou limite de '.self::ROW_LIMIT.' fiches dépassée.']);
                }
                $rows[$line] = array_combine($header, array_map(self::decode(...), $cells));
            }
            if ($rows === []) {
                throw ValidationException::withMessages(['csv' => 'Le fichier ne contient aucune fiche à importer.']);
            }

            return $rows;
        } finally {
            fclose($file);
        }
    }

    private static function decode(?string $value): string
    {
        $value = (string) $value;
        if (str_starts_with($value, "'")) {
            $rest = substr($value, 1);
            if (str_starts_with($rest, "'") || preg_match(self::DANGEROUS, $rest) === 1) {
                $value = $rest;
            }
        }

        return trim($value);
    }

    private function download(string $name, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(static function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, self::COLUMNS, ';', '"', '', "\r\n");
            foreach ($rows as $row) {
                $safe = array_map(static function (?string $value): string {
                    $value = (string) $value;

                    return (str_starts_with($value, "'") || preg_match(self::DANGEROUS, $value) === 1) ? "'".$value : $value;
                }, $row);
                fputcsv($out, $safe, ';', '"', '', "\r\n");
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }
}

<?php

declare(strict_types=1);

namespace Afree\Inventory\Application;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Inventory\Domain\InventoryDomainException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class InventoryCsv
{
    public const HEADERS = ['sku', 'counted_qty', 'reason'];

    public function __construct(
        private readonly ProductQuery $products,
        private readonly AdjustmentService $adjustments,
    ) {}

    /** Import draft counts atomically. Only the existing inventory validation may change stock. */
    public function importCounts(string $path, string $organizationId, string $adjustmentId, int $userId): int
    {
        $rows = $this->readCounts($path);

        return DB::transaction(function () use ($rows, $organizationId, $adjustmentId, $userId): int {
            $seen = [];
            foreach ($rows as [$line, $sku, $quantity, $reason]) {
                $product = $this->products->findActiveBySku($organizationId, $sku);
                if ($product === null) {
                    throw new InvalidArgumentException("Ligne {$line} : référence active introuvable ({$sku}).");
                }
                if (isset($seen[$product->id])) {
                    throw new InvalidArgumentException("Ligne {$line} : référence en double ({$sku}).");
                }
                $seen[$product->id] = true;

                try {
                    $this->adjustments->recordCount($organizationId, $adjustmentId, $product->id, $quantity, $reason, $userId);
                } catch (InventoryDomainException $e) {
                    throw new InvalidArgumentException("Ligne {$line} : ".$e->getMessage(), previous: $e);
                }
            }

            return count($rows);
        });
    }

    /** @return list<array{int, string, string, ?string}> */
    private function readCounts(string $path): array
    {
        $file = fopen($path, 'rb');
        if ($file === false) {
            throw new InvalidArgumentException('Le fichier CSV est illisible.');
        }

        try {
            $header = fgets($file);
            if ($header === false) {
                throw new InvalidArgumentException('Le fichier CSV est vide.');
            }
            if (str_starts_with($header, "\xEF\xBB\xBF")) {
                $header = substr($header, 3);
            }
            $separator = str_contains($header, ';') ? ';' : ',';
            if ($this->parseLine($header, $separator, 1) !== self::HEADERS) {
                throw new InvalidArgumentException('Colonnes attendues : sku, counted_qty, reason (dans cet ordre).');
            }

            $rows = [];
            $line = 1;
            while (($raw = fgets($file)) !== false) {
                ++$line;
                if (trim($raw) === '') {
                    continue;
                }
                if (count($rows) >= 500) {
                    throw new InvalidArgumentException('Le fichier ne doit pas dépasser 500 comptages.');
                }
                [$sku, $quantity, $reason] = $this->parseLine($raw, $separator, $line);
                if ($sku === '' || mb_strlen($sku) > 80 || $quantity === '' || mb_strlen($quantity) > 20 || mb_strlen($reason) > 255) {
                    throw new InvalidArgumentException("Ligne {$line} : référence et quantité requises ; quantité limitée à 20 caractères, motif à 255.");
                }
                $rows[] = [$line, $sku, str_replace(',', '.', $quantity), $reason === '' ? null : $reason];
            }

            if ($rows === []) {
                throw new InvalidArgumentException('Ajoutez au moins un comptage dans le fichier CSV.');
            }

            return $rows;
        } finally {
            fclose($file);
        }
    }

    /** @return array{string, string, string} */
    private function parseLine(string $raw, string $separator, int $line): array
    {
        $data = rtrim($raw, "\r\n");
        $field = '(?:"(?:[^"]|"")*"|[^"'.$separator.']*)';
        if (!mb_check_encoding($data, 'UTF-8') || str_contains($data, "\0")
            || preg_match('/^'.$field.'(?:'.$separator.$field.'){2}$/D', $data) !== 1) {
            throw new InvalidArgumentException("Ligne {$line} : utilisez trois cellules CSV sur une seule ligne, en UTF-8.");
        }
        $cells = str_getcsv($data, $separator, '"', '');

        return [trim((string) $cells[0]), trim((string) $cells[1]), trim((string) $cells[2])];
    }

    /** @param list<string> $columns @param iterable<list<string>> $rows */
    public static function download(string $name, array $columns, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(static function () use ($columns, $rows): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $columns, ';', '"', '', "\r\n");
            foreach ($rows as $row) {
                fputcsv($out, $row, ';', '"', '', "\r\n");
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public static function spreadsheetText(string $value): string
    {
        return preg_match('/^[\p{Z}\x00\x0B\x0C]*(?:[=+@-]|[\t\r\n])/u', $value) === 1
            ? "'".$value : $value;
    }

    /** @param iterable<array<string, mixed>> $levels @return iterable<list<string>> */
    public static function stockRows(iterable $levels): iterable
    {
        foreach ($levels as $level) {
            yield [
                self::spreadsheetText((string) $level['sku']),
                self::spreadsheetText((string) $level['product_name']),
                self::spreadsheetText((string) $level['unit_code']),
                self::spreadsheetText((string) $level['warehouse_code']),
                self::spreadsheetText((string) $level['warehouse_name']),
                (string) $level['physical_quantity'],
                (string) $level['reserved_quantity'],
                (string) $level['available_quantity'],
                (string) ($level['expected_quantity'] ?? ''),
                $level['archived'] ? '1' : '0',
            ];
        }
    }
}

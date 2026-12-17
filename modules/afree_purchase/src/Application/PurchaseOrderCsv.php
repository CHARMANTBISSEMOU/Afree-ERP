<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Catalog\Contracts\Services\ProductQuery;
use Afree\Partners\Contracts\Services\PartnerSearch;
use Afree\Purchase\Domain\MoneyCalculator;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Infrastructure\Models\PurchaseOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

final class PurchaseOrderCsv
{
    public const HEADERS = [
        'reference_import', 'reference_fournisseur', 'reference_article', 'quantite', 'prix_unitaire_ht',
        'taux_taxe', 'devise', 'date_livraison_prevue',
    ];

    public function __construct(
        private readonly PartnerSearch $partners,
        private readonly ProductQuery $products,
        private readonly PurchaseOrderService $orders,
    ) {}

    public function parse(string $organizationId, string $path): array
    {
        $input = fopen($path, 'rb');
        if ($input === false) {
            throw ValidationException::withMessages(['csv' => 'Impossible de lire le fichier.']);
        }

        try {
            $first = fgets($input) ?: '';
            $separator = str_contains($first, ';') ? ';' : ',';
            rewind($input);
            if (str_starts_with($first, "\xEF\xBB\xBF")) {
                fseek($input, 3);
            }
            $header = fgetcsv($input, 0, $separator, '"', '');
            if (! is_array($header)
                || count(array_unique($header)) !== count($header)
                || array_diff(array_slice(self::HEADERS, 0, 5), $header) !== []
                || array_diff($header, self::HEADERS) !== []) {
                throw ValidationException::withMessages(['csv' => 'Colonnes incorrectes : utilisez le modèle CSV des commandes fournisseurs.']);
            }

            $groups = $errors = $suppliers = $products = [];
            for ($number = 2; ($row = fgetcsv($input, 0, $separator, '"', '')) !== false; ++$number) {
                if ($number > 1001) {
                    throw ValidationException::withMessages(['csv' => 'Le fichier ne peut pas contenir plus de 1 000 lignes.']);
                }
                if ($row === [null]) {
                    continue;
                }
                if (count($row) !== count($header) || ! mb_check_encoding($row, 'UTF-8')) {
                    $errors[] = "Ligne {$number} : colonnes ou encodage UTF-8 incorrects.";
                    continue;
                }
                $values = array_combine($header, array_map(static fn ($value): string => trim((string) $value), $row));
                try {
                    $this->append($organizationId, $values, $groups, $suppliers, $products);
                } catch (InvalidArgumentException $e) {
                    $errors[] = "Ligne {$number} : ".$e->getMessage();
                }
            }
        } finally {
            fclose($input);
        }

        if ($groups === [] && $errors === []) {
            $errors[] = 'Le fichier ne contient aucune ligne de commande.';
        }
        foreach (array_chunk(array_keys($groups), 200) as $keys) {
            foreach (PurchaseOrder::query()->where('organization_id', $organizationId)->whereIn('csv_import_key', $keys)
                ->pluck('reference', 'csv_import_key') as $key => $reference) {
                $errors[] = "La référence d’import {$key} a déjà créé la commande {$reference}.";
            }
        }

        return ['groups' => $groups, 'errors' => $errors];
    }

    public function confirm(string $organizationId, array $groups, int $actorId): void
    {
        DB::transaction(function () use ($organizationId, $groups, $actorId): void {
            foreach ($groups as $key => $group) {
                if ($group['date'] !== null && $group['date'] < now()->toDateString()) {
                    throw new PurchaseDomainException('purchase.csv_delivery_date_expired', 'Une date de livraison est maintenant passée. Analysez à nouveau le fichier.', 422);
                }
                $this->orders->create(
                    $organizationId,
                    $group['supplier_id'],
                    $group['currency'],
                    $group['lines'],
                    $actorId,
                    $group['date'],
                    (string) $key
                );
            }
        });
    }

    private function append(string $organizationId, array $row, array &$groups, array &$suppliers, array &$products): void
    {
        $key = strtoupper($row['reference_import']);
        $supplierRef = $row['reference_fournisseur'];
        $sku = $row['reference_article'];
        $date = ($row['date_livraison_prevue'] ?? '') ?: null;
        $currency = strtoupper(($row['devise'] ?? '') ?: (string) config('purchase.currency', 'XAF'));
        $qty = str_replace(',', '.', $row['quantite']);
        $price = str_replace(',', '.', $row['prix_unitaire_ht']);
        $tax = str_replace(',', '.', ($row['taux_taxe'] ?? '') ?: '0');

        if (! preg_match('/^[A-Z0-9][A-Z0-9_.-]{0,63}$/D', $key)) {
            throw new InvalidArgumentException('Référence d’import obligatoire (64 caractères maximum : lettres, chiffres, points, tirets).');
        }
        if (! preg_match('/^[A-Z]{3}$/D', $currency) || Validator::make(['date' => $date],
            ['date' => 'nullable|date_format:Y-m-d|after_or_equal:today'])->fails()) {
            throw new InvalidArgumentException('Devise sur 3 lettres et date de livraison AAAA-MM-JJ, non passée.');
        }
        if ($supplierRef === '' || mb_strlen($supplierRef) > 64 || $sku === '' || mb_strlen($sku) > 64) {
            throw new InvalidArgumentException('Les références d’un fournisseur et d’un article existants sont obligatoires.');
        }
        if (! preg_match('/^\d{1,11}(?:\.\d{1,3})?$/D', $qty)
            || ! preg_match('/^\d{1,12}(?:\.\d{1,2})?$/D', $price)
            || ! preg_match('/^\d{1,3}(?:\.\d{1,4})?$/D', $tax)) {
            throw new InvalidArgumentException('Quantité, prix unitaire HT ou taux de taxe invalide.');
        }
        $lineTotal = MoneyCalculator::lineTotals($qty, $price, $tax)['incl_tax'];
        $total = bcadd($groups[$key]['total'] ?? '0.00', $lineTotal, 2);
        if (bccomp($total, '999999999999.99', 2) > 0) {
            throw new InvalidArgumentException('Le montant maximal d’une commande est dépassé.');
        }

        if (! array_key_exists($supplierRef, $suppliers)) {
            $suppliers[$supplierRef] = null;
            foreach ($this->partners->search($organizationId, $supplierRef, 'supplier', 100) as $supplier) {
                if (strcasecmp($supplier->reference, $supplierRef) === 0) {
                    $suppliers[$supplierRef] = $supplier;
                    break;
                }
            }
        }
        $supplier = $suppliers[$supplierRef];
        if ($supplier === null) {
            throw new InvalidArgumentException('Aucun fournisseur actif de cette organisation ne correspond à la référence.');
        }
        if (! array_key_exists($sku, $products)) {
            $products[$sku] = $this->products->findActiveBySku($organizationId, $sku);
        }
        $product = $products[$sku];
        if (! $product?->isStockable()) {
            throw new InvalidArgumentException('Aucun article stockable ou consommable actif ne correspond à la référence.');
        }

        $group = $groups[$key] ?? [
            'supplier_id' => $supplier->id, 'supplier_name' => $supplier->name, 'currency' => $currency, 'date' => $date, 'lines' => [],
        ];
        if ($group['supplier_id'] !== $supplier->id || $group['currency'] !== $currency || $group['date'] !== $date) {
            throw new InvalidArgumentException('Le fournisseur, la devise et la date doivent être identiques pour la même référence d’import.');
        }

        $group['lines'][] = ['product_id' => $product->id, 'ordered_qty' => $qty, 'negotiated_unit_price' => $price, 'tax_rate' => $tax];
        $groups[$key] = $group;
        $groups[$key]['total'] = $total;
    }
}

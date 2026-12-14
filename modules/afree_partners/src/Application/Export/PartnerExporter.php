<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Export;

use Afree\Partners\Application\Csv\CsvCellSanitizer;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;

/**
 * Tâche D4 : exporte en CSV la liste filtrée des clients ou des fournisseurs (mêmes filtres et même tri que l'annuaire).
 * Le fichier a les colonnes du modèle d'import (plus la référence, le statut et la date de création) : il peut être réimporté.
 *
 * Les règles de filtre sont celles de PartnerListing (M2-C), reprises ici pour ne pas modifier son fichier ;
 * un test compare les deux (PartnerExporterTest::test_filters_give_the_same_partners_as_the_directory_listing).
 *
 * Concepts POO / PHP utilisés :
 * - Constantes de classe (COLUMNS, SORTS) : liste fixe des colonnes exportées et liste blanche des tris.
 * - Constructeur de requête (Builder) : query() ne lit rien, il prépare la requête ; cursor() lit ensuite une fiche à la fois, sans tout charger en mémoire.
 * - Flux (resource) passé en paramètre : le même code écrit vers la réponse HTTP ou vers un flux en mémoire (tests).
 * - Fonction fléchée statique et opérateur ternaire : conversion d'un booléen en « oui » / « non ».
 */
final class PartnerExporter
{
    public const DEFAULT_MAX_ROWS = 10000;

    /** @var list<string> */
    public const COLUMNS = ['reference', 'name', 'kind', 'is_customer', 'is_supplier', 'trade_name', 'tax_id', 'email', 'phone', 'website', 'notes', 'status', 'created_at'];

    private const SORTS = ['name', 'reference', 'status', 'created_at'];

    /** Numéro de téléphone international sans lettre : inoffensif pour Excel, on le garde lisible (« +237 600… »). */
    private const SAFE_PHONE = '/^\+[0-9][0-9 ().\-]*$/';

    /** Nombre maximal de lignes exportables (modifiable par partners.export.max_rows). */
    public function maxRows(): int
    {
        return max(1, (int) config('partners.export.max_rows', self::DEFAULT_MAX_ROWS));
    }

    /**
     * Fiches de la liste filtrée, sans pagination.
     *
     * @param  array<string, mixed>  $filters  q, status (ou state), category_id, sort, direction
     * @return Builder<Partner>
     */
    public function query(string $organizationId, string $role, array $filters = []): Builder
    {
        if (! in_array($role, PartnersGate::ROLES, true)) {
            throw new InvalidArgumentException('Rôle inconnu : '.$role);
        }

        $query = Partner::query()->forOrganization($organizationId)->where('is_'.$role, true);
        $status = $filters['status'] ?? $filters['state'] ?? 'active';
        if ($status !== 'all') {
            $query->where('status', $status);
        }
        if (($filters['category_id'] ?? '') !== '') {
            $query->where('category_id', $filters['category_id']);
        }

        $term = trim((string) ($filters['q'] ?? ''));
        if ($term !== '') {
            // Le caractère ! neutralise les jokers saisis ; la recherche reste littérale et paramétrée.
            $pattern = '%'.strtr(mb_strtolower($term), ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(function (Builder $builder) use ($pattern): void {
                foreach (['name', 'trade_name', 'reference', 'tax_id', 'email', 'phone'] as $column) {
                    $builder->orWhereRaw("LOWER({$column}) LIKE ? ESCAPE '!'", [$pattern]);
                }
            });
        }

        $sort = in_array($filters['sort'] ?? 'name', self::SORTS, true) ? ($filters['sort'] ?? 'name') : 'name';
        $direction = ($filters['direction'] ?? 'asc') === 'desc' ? 'desc' : 'asc';

        return $query->orderBy($sort, $direction)->orderBy('id');
    }

    /**
     * Écrit le CSV (UTF-8 avec BOM, séparateur « ; ») dans le flux et renvoie le nombre de fiches écrites.
     *
     * @param  resource  $stream
     * @param  array<string, mixed>  $filters
     */
    public function write($stream, string $organizationId, string $role, array $filters = []): int
    {
        fwrite($stream, "\xEF\xBB\xBF");
        fputcsv($stream, self::COLUMNS, ';', '"', '');

        $written = 0;
        foreach ($this->query($organizationId, $role, $filters)->cursor() as $partner) {
            fputcsv($stream, $this->row($partner), ';', '"', '');
            $written++;
        }

        return $written;
    }

    public function filename(string $role): string
    {
        return ($role === 'customer' ? 'clients' : 'fournisseurs').'-'.now()->format('Y-m-d').'.csv';
    }

    /** @return list<string> */
    private function row(Partner $partner): array
    {
        $yesNo = static fn (bool $value): string => $value ? 'oui' : 'non';
        $text = static fn (?string $value): string => CsvCellSanitizer::neutralize((string) $value);
        $phone = (string) $partner->phone;

        return [
            $partner->reference,
            $text($partner->name),
            $partner->kind->value,
            $yesNo((bool) $partner->is_customer),
            $yesNo((bool) $partner->is_supplier),
            $text($partner->trade_name),
            $text($partner->tax_id),
            $text($partner->email),
            preg_match(self::SAFE_PHONE, $phone) === 1 ? $phone : $text($phone),
            $text($partner->website),
            $text($partner->notes),
            $partner->status->value,
            $partner->created_at?->format('Y-m-d') ?? '',
        ];
    }
}

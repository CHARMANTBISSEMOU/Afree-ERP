<?php

declare(strict_types=1);

namespace Afree\Reporting\Domain\Report;

/**
 * Résultat normalisé d'un rapport, prêt pour l'affichage écran, l'API JSON et les exports CSV/PDF.
 *
 * Règle métier clé : lorsque $sourceStatus === 'unavailable', les montants valent null et
 * sont affichés comme « Données indisponibles » — jamais 0. Lorsque $sourceStatus === 'active_empty',
 * la source est active sans résultat et les montants valent 0.
 */
final readonly class ReportResult
{
    /**
     * @param  array<string, int|null>  $summary
     * @param  list<string>  $columns
     * @param  list<list<string|int|float|null>>  $rows
     */
    public function __construct(
        public ReportCode $code,
        public string $organizationId,
        public ReportFilter $filter,
        public string $currency,
        public string $sourceStatus,
        public ?string $lastUpdatedAt,
        public array $summary,
        public array $columns,
        public array $rows,
    ) {}

    public function isSourceUnavailable(): bool
    {
        return $this->sourceStatus === 'unavailable';
    }

    public function isDelayed(): bool
    {
        return $this->sourceStatus === 'delayed';
    }

    public function rowCount(): int
    {
        return count($this->rows);
    }

    public function formatAmount(?int $amount): string
    {
        if ($this->isSourceUnavailable() || $amount === null) {
            return __('reporting::reporting.states.unavailable');
        }

        return number_format($amount, 0, ',', ' ').' '.$this->currency;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'report_code' => $this->code->value,
            'organization_id' => $this->organizationId,
            'filters' => $this->filter->toArray(),
            'currency' => $this->currency,
            'source_status' => $this->sourceStatus,
            'last_updated_at' => $this->lastUpdatedAt,
            'summary' => $this->summary,
            'columns' => $this->columns,
            'rows' => $this->rows,
            'row_count' => $this->rowCount(),
        ];
    }
}

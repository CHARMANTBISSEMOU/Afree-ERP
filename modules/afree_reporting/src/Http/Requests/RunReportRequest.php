<?php

declare(strict_types=1);

namespace Afree\Reporting\Http\Requests;

use Afree\Reporting\Domain\Report\ReportFilter;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validation des paramètres de filtrage d'un rapport (période, fuseau, exécution existante).
 */
final class RunReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
            'timezone' => ['nullable', 'timezone:all'],
            'currency' => ['nullable', 'in:XAF,XOF,EUR,USD'],
            'run_id' => ['nullable', 'uuid'],
        ];
    }

    public function toFilter(): ReportFilter
    {
        return ReportFilter::fromArray($this->validated());
    }
}

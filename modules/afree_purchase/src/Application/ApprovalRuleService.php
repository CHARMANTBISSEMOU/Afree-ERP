<?php

declare(strict_types=1);

namespace Afree\Purchase\Application;

use Afree\Purchase\Domain\MoneyCalculator;
use Afree\Purchase\Domain\PurchaseDomainException;
use Afree\Purchase\Infrastructure\Models\ApprovalRule;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * Gestion des règles de seuil d'approbation par organisation.
 */
final class ApprovalRuleService
{
    /** @return Collection<int, ApprovalRule> */
    public function list(string $organizationId, bool $activeOnly = false): Collection
    {
        $query = ApprovalRule::query()
            ->where('organization_id', $organizationId)
            ->orderBy('min_amount')
            ->orderBy('created_at');

        if ($activeOnly) {
            $query->where('is_active', true);
        }

        return $query->get();
    }

    /** @param array{name: string, min_amount: string, max_amount?: ?string, currency?: string, required_approvals: int, is_active?: bool} $data */
    public function create(string $organizationId, array $data): ApprovalRule
    {
        [$min, $max, $currency, $required] = $this->validateAmounts($data);

        return ApprovalRule::create([
            'organization_id' => $organizationId,
            'name' => trim($data['name']),
            'min_amount' => $min,
            'max_amount' => $max,
            'currency' => $currency,
            'required_approvals' => $required,
            'is_active' => $data['is_active'] ?? true,
        ]);
    }

    /** @param array{name?: string, min_amount?: string, max_amount?: ?string, currency?: string, required_approvals?: int, is_active?: bool} $data */
    public function update(string $organizationId, string $ruleId, array $data): ApprovalRule
    {
        $rule = ApprovalRule::query()
            ->where('organization_id', $organizationId)
            ->where('id', $ruleId)
            ->first();

        if ($rule === null) {
            throw new PurchaseDomainException(
                'purchase.approval_rule_not_found',
                'Règle d’approbation introuvable pour l’organisation active.',
                404
            );
        }

        $merged = [
            'name' => $data['name'] ?? $rule->name,
            'min_amount' => $data['min_amount'] ?? (string) $rule->min_amount,
            'max_amount' => array_key_exists('max_amount', $data) ? $data['max_amount'] : ($rule->max_amount !== null ? (string) $rule->max_amount : null),
            'currency' => $data['currency'] ?? (string) $rule->currency,
            'required_approvals' => $data['required_approvals'] ?? (int) $rule->required_approvals,
            'is_active' => $data['is_active'] ?? (bool) $rule->is_active,
        ];

        [$min, $max, $currency, $required] = $this->validateAmounts($merged);

        $rule->update([
            'name' => trim((string) $merged['name']),
            'min_amount' => $min,
            'max_amount' => $max,
            'currency' => $currency,
            'required_approvals' => $required,
            'is_active' => (bool) $merged['is_active'],
        ]);

        return $rule->refresh();
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: string, 1: ?string, 2: string, 3: int}
     */
    private function validateAmounts(array $data): array
    {
        try {
            $min = MoneyCalculator::format((string) ($data['min_amount'] ?? '0'));
            $rawMax = $data['max_amount'] ?? null;
            $max = $rawMax !== null && trim((string) $rawMax) !== ''
                ? MoneyCalculator::format((string) $rawMax)
                : null;
        } catch (InvalidArgumentException $e) {
            throw new PurchaseDomainException('purchase.invalid_threshold_amount', $e->getMessage(), 422);
        }

        if (bccomp($min, '0', 2) < 0) {
            throw new PurchaseDomainException(
                'purchase.invalid_threshold_amount',
                'Le montant minimum ne peut pas être négatif.',
                422
            );
        }

        if ($max !== null && bccomp($max, $min, 2) < 0) {
            throw new PurchaseDomainException(
                'purchase.invalid_threshold_amount',
                'Le montant maximum doit être supérieur ou égal au montant minimum.',
                422
            );
        }

        $required = (int) ($data['required_approvals'] ?? 1);
        if ($required < 0) {
            throw new PurchaseDomainException(
                'purchase.invalid_required_approvals',
                'Le nombre d’approbations requises doit être positif ou nul.',
                422
            );
        }

        $currency = strtoupper(trim((string) ($data['currency'] ?? config('purchase.currency', 'XAF'))));
        if (strlen($currency) !== 3) {
            throw new PurchaseDomainException(
                'purchase.invalid_currency',
                'Le code devise doit comporter exactement 3 caractères.',
                422
            );
        }

        return [$min, $max, $currency, $required];
    }
}

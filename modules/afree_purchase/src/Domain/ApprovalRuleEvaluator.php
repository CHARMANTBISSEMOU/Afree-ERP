<?php

declare(strict_types=1);

namespace Afree\Purchase\Domain;

/**
 * Évaluation pure des règles de seuil et des contraintes d'approbation.
 */
final class ApprovalRuleEvaluator
{
    /**
     * Détermine le nombre d'approbations requises et le seuil retenu à partir des règles actives.
     *
     * @param  list<array{min_amount: string, max_amount: ?string, currency: string, required_approvals: int, is_active: bool}>  $rules
     * @return array{required_approvals: int, threshold_snapshot: ?string}
     */
    public static function evaluate(string $totalInclTax, string $currency, array $rules): array
    {
        $normalizedCurrency = strtoupper(trim($currency));
        $matching = [];

        foreach ($rules as $rule) {
            if (! $rule['is_active']) {
                continue;
            }
            if (strtoupper(trim($rule['currency'])) !== $normalizedCurrency) {
                continue;
            }
            if (bccomp($totalInclTax, $rule['min_amount'], 2) < 0) {
                continue;
            }
            if ($rule['max_amount'] !== null && bccomp($totalInclTax, $rule['max_amount'], 2) > 0) {
                continue;
            }

            $matching[] = $rule;
        }

        if ($matching === []) {
            return [
                'required_approvals' => 0,
                'threshold_snapshot' => null,
            ];
        }

        usort($matching, static function (array $a, array $b): int {
            $byCount = $b['required_approvals'] <=> $a['required_approvals'];
            if ($byCount !== 0) {
                return $byCount;
            }

            return bccomp($b['min_amount'], $a['min_amount'], 2);
        });

        $selected = $matching[0];

        return [
            'required_approvals' => max(0, $selected['required_approvals']),
            'threshold_snapshot' => $selected['required_approvals'] > 0
                ? MoneyCalculator::format($selected['min_amount'])
                : null,
        ];
    }

    /**
     * Vérifie qu'un utilisateur est autorisé à approuver une commande donnée.
     * L'auteur d'une commande ne peut jamais approuver sa propre commande.
     *
     * @param  list<int>  $existingApproverIds
     *
     * @throws PurchaseDomainException
     */
    public static function assertCanApprove(
        PurchaseOrderStatus $status,
        ?int $createdBy,
        int $actorId,
        array $existingApproverIds,
    ): void {
        if ($status !== PurchaseOrderStatus::PendingApproval) {
            throw new PurchaseDomainException(
                'purchase.order_not_pending_approval',
                'Seule une commande en attente d’approbation peut être approuvée.',
                422
            );
        }

        if ($createdBy !== null && $createdBy === $actorId) {
            throw new PurchaseDomainException(
                'purchase.self_approval_forbidden',
                'L’auteur d’une commande ne peut pas approuver sa propre commande.',
                403
            );
        }

        if (in_array($actorId, $existingApproverIds, true)) {
            throw new PurchaseDomainException(
                'purchase.already_approved_by_actor',
                'Vous avez déjà enregistré une approbation pour cette commande.',
                422
            );
        }
    }
}

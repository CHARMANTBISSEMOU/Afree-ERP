<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Referential;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Referential\PaymentTerm;
use Afree\Partners\Domain\Referential\ReferentialRuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Crée ou modifie une condition de paiement dans une transaction (tâche B4).
 */
final class SavePaymentTerm
{
    public function create(string $code, string $label, int $days, bool $isActive, Actor $actor): PaymentTerm
    {
        if ($days < 0) {
            throw ReferentialRuleViolation::negativeDays();
        }

        $cleanCode = strtoupper(trim($code));
        $cleanLabel = trim($label);

        return DB::transaction(function () use ($cleanCode, $cleanLabel, $days, $isActive, $actor): PaymentTerm {
            $duplicate = PaymentTerm::query()
                ->forOrganization($actor->organizationId)
                ->where('code', $cleanCode)
                ->exists();

            if ($duplicate) {
                throw ReferentialRuleViolation::duplicatePaymentTerm();
            }

            $term = new PaymentTerm;
            $term->organization_id = $actor->organizationId;
            $term->code = $cleanCode;
            $term->label = $cleanLabel;
            $term->days = $days;
            $term->is_active = $isActive;
            $term->created_by = $actor->userId;
            $term->updated_by = $actor->userId;

            try {
                $term->save();
            } catch (QueryException) {
                throw ReferentialRuleViolation::duplicatePaymentTerm();
            }

            return $term;
        });
    }

    public function update(PaymentTerm $term, string $code, string $label, int $days, bool $isActive, Actor $actor): PaymentTerm
    {
        if ($days < 0) {
            throw ReferentialRuleViolation::negativeDays();
        }

        $cleanCode = strtoupper(trim($code));
        $cleanLabel = trim($label);

        return DB::transaction(function () use ($term, $cleanCode, $cleanLabel, $days, $isActive, $actor): PaymentTerm {
            $duplicate = PaymentTerm::query()
                ->forOrganization($actor->organizationId)
                ->where('code', $cleanCode)
                ->where('id', '!=', $term->id)
                ->exists();

            if ($duplicate) {
                throw ReferentialRuleViolation::duplicatePaymentTerm();
            }

            $term->code = $cleanCode;
            $term->label = $cleanLabel;
            $term->days = $days;
            $term->is_active = $isActive;
            $term->updated_by = $actor->userId;

            try {
                $term->save();
            } catch (QueryException) {
                throw ReferentialRuleViolation::duplicatePaymentTerm();
            }

            return $term;
        });
    }
}

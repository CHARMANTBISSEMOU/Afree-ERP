<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Referential;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Referential\PartnerCategory;
use Afree\Partners\Domain\Referential\ReferentialRuleViolation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Crée ou modifie une catégorie de partenaires dans une transaction (tâche B4).
 */
final class SaveCategory
{
    public function create(string $name, bool $isActive, Actor $actor): PartnerCategory
    {
        $cleanName = trim($name);

        return DB::transaction(function () use ($cleanName, $isActive, $actor): PartnerCategory {
            $duplicate = PartnerCategory::query()
                ->forOrganization($actor->organizationId)
                ->where('name', $cleanName)
                ->exists();

            if ($duplicate) {
                throw ReferentialRuleViolation::duplicateCategory();
            }

            $category = new PartnerCategory;
            $category->organization_id = $actor->organizationId;
            $category->name = $cleanName;
            $category->is_active = $isActive;
            $category->created_by = $actor->userId;
            $category->updated_by = $actor->userId;

            try {
                $category->save();
            } catch (QueryException) {
                throw ReferentialRuleViolation::duplicateCategory();
            }

            return $category;
        });
    }

    public function update(PartnerCategory $category, string $name, bool $isActive, Actor $actor): PartnerCategory
    {
        $cleanName = trim($name);

        return DB::transaction(function () use ($category, $cleanName, $isActive, $actor): PartnerCategory {
            $duplicate = PartnerCategory::query()
                ->forOrganization($actor->organizationId)
                ->where('name', $cleanName)
                ->where('id', '!=', $category->id)
                ->exists();

            if ($duplicate) {
                throw ReferentialRuleViolation::duplicateCategory();
            }

            $category->name = $cleanName;
            $category->is_active = $isActive;
            $category->updated_by = $actor->userId;

            try {
                $category->save();
            } catch (QueryException) {
                throw ReferentialRuleViolation::duplicateCategory();
            }

            return $category;
        });
    }
}

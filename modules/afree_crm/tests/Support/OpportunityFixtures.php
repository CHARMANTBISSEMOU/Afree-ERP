<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Opportunités prêtes à lire ou à clore, insérées directement (à utiliser avec ConversionFixtures::insertLead). */
trait OpportunityFixtures
{
    /** @param array<string, mixed> $overrides */
    protected function insertOpportunity(string $organizationId, string $leadId, array $overrides = []): string
    {
        $id = (string) Str::uuid();
        DB::table('crm_opportunities')->insert(array_replace([
            'id' => $id,
            'organization_id' => $organizationId,
            'lead_id' => $leadId,
            'title' => 'Fournitures de rentrée',
            'stage' => 'proposal',
            'next_action' => 'Envoyer le devis',
            'next_action_on' => now()->addDays(3)->toDateString(),
            'owner_user_id' => null,
            'result' => null,
            'closed_at' => null,
            'created_by' => null,
            'updated_by' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));

        return $id;
    }
}

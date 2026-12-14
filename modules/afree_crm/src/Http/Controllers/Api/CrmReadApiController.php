<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Controllers\Api;

use Afree\Crm\Contracts\Dto\OpportunitySummary;
use Afree\Crm\Contracts\Services\OpportunityQuery;
use Afree\Crm\Security\CrmGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Lecture de l'API /api/v1/crm (docs/openapi.yaml).
 * Les réponses ne contiennent aucune coordonnée (e-mail, téléphone, WhatsApp, personne de contact, besoin).
 */
final class CrmReadApiController
{
    public const STATUSES = ['new', 'contacted', 'qualified', 'disqualified', 'converted'];

    public function leads(Request $request, CrmGate $gate): JsonResponse
    {
        $organizationId = $this->authorize($request, $gate, 'crm.lead.read');
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(self::STATUSES)],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);

        $page = DB::table('crm_leads')
            ->where('organization_id', $organizationId)
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate((int) ($filters['per_page'] ?? 25));

        return response()->json([
            'data' => array_map(self::leadPayload(...), $page->items()),
            'meta' => ['page' => $page->currentPage(), 'perPage' => $page->perPage(), 'total' => $page->total()],
        ]);
    }

    public function lead(Request $request, CrmGate $gate, string $id): JsonResponse
    {
        $organizationId = $this->authorize($request, $gate, 'crm.lead.read');
        $row = DB::table('crm_leads')->where('organization_id', $organizationId)->where('id', $id)->firstOrFail();

        return response()->json(['data' => self::leadPayload($row)]);
    }

    public function opportunities(Request $request, CrmGate $gate, OpportunityQuery $query): JsonResponse
    {
        $organizationId = $this->authorize($request, $gate, 'crm.opportunity.read');
        $filters = $request->validate([
            'lead_id' => ['required_without:customer_id', 'nullable', 'uuid'],
            'customer_id' => ['required_without:lead_id', 'nullable', 'uuid'],
        ]);
        $items = isset($filters['lead_id'])
            ? $query->forLead($organizationId, (string) $filters['lead_id'])
            : $query->forCustomer($organizationId, (string) $filters['customer_id']);

        return response()->json(['data' => array_map(self::opportunityPayload(...), $items)]);
    }

    public function opportunity(Request $request, CrmGate $gate, OpportunityQuery $query, string $id): JsonResponse
    {
        $organizationId = $this->authorize($request, $gate, 'crm.opportunity.read');
        $summary = $query->findById($organizationId, $id);
        abort_if($summary === null, 404);

        return response()->json(['data' => self::opportunityPayload($summary)]);
    }

    /** @return array<string, mixed> */
    private static function leadPayload(object $row): array
    {
        $date = static fn ($value): ?string => $value === null ? null : Carbon::parse($value)->toIso8601ZuluString();

        return [
            'id' => (string) $row->id,
            'name' => (string) $row->name,
            'status' => (string) $row->status,
            'source' => $row->source,
            'ownerUserId' => $row->owner_user_id === null ? null : (int) $row->owner_user_id,
            'customerId' => $row->converted_partner_id,
            'convertedAt' => $date($row->converted_at ?? null),
            'createdAt' => $date($row->created_at),
            'updatedAt' => $date($row->updated_at),
        ];
    }

    /** @return array<string, mixed> */
    private static function opportunityPayload(OpportunitySummary $o): array
    {
        return [
            'id' => $o->id,
            'leadId' => $o->leadId,
            'customerId' => $o->customerId,
            'title' => $o->title,
            'stage' => $o->stage,
            'result' => $o->result?->value,
            'ownerUserId' => $o->ownerUserId,
            'nextActionOn' => $o->nextActionOn,
            'closedAt' => $o->closedAt,
        ];
    }

    private function authorize(Request $request, CrmGate $gate, string $permission): string
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId) && $gate->allows((int) $request->user()->id, $organizationId, $permission), 403);

        return $organizationId;
    }
}

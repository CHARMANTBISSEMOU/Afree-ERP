<?php

declare(strict_types=1);

namespace Afree\Crm\Http\Controllers;

use Afree\Crm\Application\Conversion\ConversionOutcome;
use Afree\Crm\Application\Conversion\ConversionResult;
use Afree\Crm\Application\Conversion\ConvertLead;
use Afree\Crm\Application\Conversion\CustomerCandidates;
use Afree\Crm\Application\Conversion\CustomerLink;
use Afree\Crm\Http\Requests\ConvertLeadRequest;
use Afree\Crm\Security\CrmGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Conversion d'un prospect en client (écran web et API /api/v1/crm).
 * Droit exigé : crm.lead.convert, vérifié côté serveur pour l'organisation active.
 */
final class LeadConversionController
{
    public function create(Request $request, CrmGate $gate, CustomerCandidates $candidates, string $lead): View|RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        abort_unless($gate->allows((int) $request->user()->id, $organizationId, 'crm.lead.convert'), 403);
        $record = $this->find($organizationId, $lead);

        if ($record->converted_partner_id !== null) {
            return redirect()->route('crm.leads.show', $lead)->with('module_status', __('crm::crm.conversion.already_converted'));
        }

        return view('crm::leads.convert', [
            'lead' => $record,
            'candidates' => $record->status === 'qualified' ? $candidates->forLead($organizationId, $record) : [],
            'customerUrl' => static fn (string $id): string => CustomerLink::to($id),
        ]);
    }

    public function store(ConvertLeadRequest $request, ConvertLead $convert, string $lead): RedirectResponse
    {
        $organizationId = $this->organizationId($request);
        $this->find($organizationId, $lead);
        $result = $convert->handle($organizationId, $lead, (int) $request->user()->id, $request->decision());

        if ($result->isLinked()) {
            $key = $result->outcome === ConversionOutcome::AlreadyConverted ? 'already_converted' : 'converted';

            return redirect()->route('crm.leads.show', $lead)->with('module_status', __('crm::crm.conversion.'.$key));
        }

        return redirect()->route('crm.leads.conversion', $lead)
            ->withInput()
            ->with('crm_conversion_problem', [
                'outcome' => $result->outcome->value,
                'customer_id' => $result->customerId,
                'customer_url' => $result->customerId === null ? null : CustomerLink::to($result->customerId),
            ]);
    }

    public function api(ConvertLeadRequest $request, ConvertLead $convert, string $id): JsonResponse
    {
        $organizationId = $this->organizationId($request);
        $this->find($organizationId, $id);
        $result = $convert->handle($organizationId, $id, (int) $request->user()->id, $request->decision());

        return response()->json($this->payload($id, $result), $this->status($result));
    }

    /** @return array<string, mixed> aucune donnée de contact : l'identifiant suffit pour lire le client chez Partenaires */
    private function payload(string $leadId, ConversionResult $result): array
    {
        return array_filter([
            'leadId' => $leadId,
            'outcome' => $result->outcome->value,
            'customerId' => $result->customerId,
            'customerReference' => $result->customerReference,
            'reused' => $result->isLinked() ? $result->reused : null,
            'customerUrl' => $result->customerId === null ? null : CustomerLink::to($result->customerId),
            'message' => __('crm::crm.conversion.'.$result->outcome->value),
        ], static fn ($value): bool => $value !== null);
    }

    private function status(ConversionResult $result): int
    {
        return match ($result->outcome) {
            ConversionOutcome::Converted => 201,
            ConversionOutcome::AlreadyConverted => 200,
            ConversionOutcome::Archived, ConversionOutcome::DuplicateTaxId, ConversionOutcome::NotConvertible => 409,
            ConversionOutcome::CustomerNotFound, ConversionOutcome::InvalidData => 422,
        };
    }

    private function find(string $organizationId, string $id): object
    {
        return DB::table('crm_leads')->where('organization_id', $organizationId)->where('id', $id)->firstOrFail();
    }

    private function organizationId(Request $request): string
    {
        $organizationId = $request->attributes->get('organization_id');
        abort_unless(is_string($organizationId), 403);

        return $organizationId;
    }
}

<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Contact;

use Afree\Partners\Application\Contact\CreateContact;
use Afree\Partners\Application\Contact\RemoveContact;
use Afree\Partners\Application\Contact\UpdateContact;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Contact\Contact;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Contrôleur API REST pour /api/v1/partners/{partner}/contacts (tâche B2).
 *
 * Concepts POO / PHP utilisés :
 * - Enveloppe normalisée {data, meta} et codes HTTP REST (200, 201 + Location, 204, 403, 404, 409, 422).
 * - Erreurs métier traduites au format RFC 9457 application/problem+json.
 */
final class ContactApiController
{
    public function __construct(private readonly PartnersGate $gate) {}

    public function index(Request $request, string $partner): JsonResponse
    {
        $model = $this->findPartner($request, $partner);
        abort_unless(
            $this->gate->allowsAny((int) $request->user()->id, $this->org($request), 'read', $model->roles()),
            403
        );

        $contacts = Contact::query()
            ->forOrganization($this->org($request))
            ->forPartner($model->id)
            ->orderByDesc('is_primary')
            ->orderBy('full_name')
            ->get();

        return response()->json([
            'data' => ContactResource::collection($contacts)->resolve($request),
            'meta' => ['total' => $contacts->count()],
        ]);
    }

    public function store(ContactRequest $request, CreateContact $create, string $partner): JsonResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);

        try {
            $contact = $create->handle($model, $request->toInput(), Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->problem($e);
        }

        return response()->json([
            'data' => (new ContactResource($contact))->resolve($request),
            'meta' => [],
        ], 201)->header('Location', '/api/v1/partners/'.$model->id.'/contacts/'.$contact->id);
    }

    public function update(ContactRequest $request, UpdateContact $update, string $partner, string $contact): JsonResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);
        $contactModel = $this->findContact($request, $model, $contact);

        try {
            $updated = $update->handle($model, $contactModel, $request->toInput(), Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->problem($e);
        }

        return response()->json([
            'data' => (new ContactResource($updated))->resolve($request),
            'meta' => [],
        ]);
    }

    public function destroy(Request $request, RemoveContact $remove, string $partner, string $contact): Response|JsonResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);
        $contactModel = $this->findContact($request, $model, $contact);

        try {
            $remove->handle($model, $contactModel, Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->problem($e);
        }

        return response()->noContent();
    }

    private function findPartner(Request $request, string $partnerId): Partner
    {
        return Partner::query()->forOrganization($this->org($request))->findOrFail($partnerId);
    }

    private function findContact(Request $request, Partner $partner, string $contactId): Contact
    {
        return Contact::query()
            ->forOrganization($this->org($request))
            ->forPartner($partner->id)
            ->findOrFail($contactId);
    }

    private function authorizeUpdate(Request $request, Partner $partner): void
    {
        abort_unless(
            $this->gate->allowsAll((int) $request->user()->id, $this->org($request), 'update', $partner->roles()),
            403
        );
    }

    private function problem(PartnerRuleViolation $e): JsonResponse
    {
        return response()->json([
            'type' => 'https://afree-erp.dev/errors/'.str_replace('partners.', '', $e->errorCode),
            'title' => __('partners::partners.errors.'.substr($e->errorCode, strlen('partners.'))),
            'status' => $e->status,
            'code' => $e->errorCode,
        ], $e->status)->header('Content-Type', 'application/problem+json');
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }
}

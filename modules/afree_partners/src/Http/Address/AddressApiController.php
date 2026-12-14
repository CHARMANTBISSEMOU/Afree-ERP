<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Address;

use Afree\Partners\Application\Address\CreateAddress;
use Afree\Partners\Application\Address\RemoveAddress;
use Afree\Partners\Application\Address\UpdateAddress;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Address\Address;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Contrôleur API REST pour /api/v1/partners/{partner}/addresses (tâche B3).
 */
final class AddressApiController
{
    public function __construct(private readonly PartnersGate $gate) {}

    public function index(Request $request, string $partner): JsonResponse
    {
        $model = $this->findPartner($request, $partner);
        abort_unless(
            $this->gate->allowsAny((int) $request->user()->id, $this->org($request), 'read', $model->roles()),
            403
        );

        $addresses = Address::query()
            ->forOrganization($this->org($request))
            ->forPartner($model->id)
            ->orderBy('type')
            ->orderByDesc('is_default')
            ->orderBy('city')
            ->get();

        return response()->json([
            'data' => AddressResource::collection($addresses)->resolve($request),
            'meta' => ['total' => $addresses->count()],
        ]);
    }

    public function store(AddressRequest $request, CreateAddress $create, string $partner): JsonResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);

        try {
            $address = $create->handle($model, $request->toInput(), Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->problem($e);
        }

        return response()->json([
            'data' => (new AddressResource($address))->resolve($request),
            'meta' => [],
        ], 201)->header('Location', '/api/v1/partners/'.$model->id.'/addresses/'.$address->id);
    }

    public function update(AddressRequest $request, UpdateAddress $update, string $partner, string $address): JsonResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);
        $addressModel = $this->findAddress($request, $model, $address);

        try {
            $updated = $update->handle($model, $addressModel, $request->toInput(), Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->problem($e);
        }

        return response()->json([
            'data' => (new AddressResource($updated))->resolve($request),
            'meta' => [],
        ]);
    }

    public function destroy(Request $request, RemoveAddress $remove, string $partner, string $address): Response|JsonResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);
        $addressModel = $this->findAddress($request, $model, $address);

        try {
            $remove->handle($model, $addressModel, Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->problem($e);
        }

        return response()->noContent();
    }

    private function findPartner(Request $request, string $partnerId): Partner
    {
        return Partner::query()->forOrganization($this->org($request))->findOrFail($partnerId);
    }

    private function findAddress(Request $request, Partner $partner, string $addressId): Address
    {
        return Address::query()
            ->forOrganization($this->org($request))
            ->forPartner($partner->id)
            ->findOrFail($addressId);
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

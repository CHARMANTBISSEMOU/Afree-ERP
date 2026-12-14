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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Contrôleur web mince pour les adresses sur la fiche partenaire (tâche B3).
 */
final class AddressController
{
    public function __construct(private readonly PartnersGate $gate) {}

    public function store(AddressRequest $request, CreateAddress $create, string $partner): RedirectResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);

        try {
            $create->handle($model, $request->toInput(), Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->archivedRedirect($model);
        }

        return redirect()->to(route('partners.show', $model->id).'#adresses')
            ->with('module_status', __('partners::addresses.flash.created'));
    }

    public function update(AddressRequest $request, UpdateAddress $update, string $partner, string $address): RedirectResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);
        $addressModel = $this->findAddress($request, $model, $address);

        try {
            $update->handle($model, $addressModel, $request->toInput(), Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->archivedRedirect($model);
        }

        return redirect()->to(route('partners.show', $model->id).'#adresses')
            ->with('module_status', __('partners::addresses.flash.updated'));
    }

    public function destroy(Request $request, RemoveAddress $remove, string $partner, string $address): RedirectResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);
        $addressModel = $this->findAddress($request, $model, $address);

        try {
            $remove->handle($model, $addressModel, Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->archivedRedirect($model);
        }

        return redirect()->to(route('partners.show', $model->id).'#adresses')
            ->with('module_status', __('partners::addresses.flash.deleted'));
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

    private function archivedRedirect(Partner $partner): RedirectResponse
    {
        return redirect()->to(route('partners.show', $partner->id).'#adresses')
            ->withErrors(['status' => __('partners::partners.errors.archived')]);
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }
}

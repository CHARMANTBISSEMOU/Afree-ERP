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
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Contrôleur web mince pour la gestion des contacts sur la fiche partenaire (tâche B2).
 *
 * Concepts POO / PHP utilisés :
 * - Contrôleur mince : aucune règle métier ni transaction ici, tout est délégué aux cas d'usage.
 * - Contrôle d'accès à trois niveaux : authentifié -> permission PartnersGate -> organisation.
 */
final class ContactController
{
    public function __construct(private readonly PartnersGate $gate) {}

    public function store(ContactRequest $request, CreateContact $create, string $partner): RedirectResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);

        try {
            $create->handle($model, $request->toInput(), Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->archivedRedirect($model);
        }

        return redirect()->to(route('partners.show', $model->id).'#contacts')
            ->with('module_status', __('partners::contacts.flash.created'));
    }

    public function update(ContactRequest $request, UpdateContact $update, string $partner, string $contact): RedirectResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);
        $contactModel = $this->findContact($request, $model, $contact);

        try {
            $update->handle($model, $contactModel, $request->toInput(), Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->archivedRedirect($model);
        }

        return redirect()->to(route('partners.show', $model->id).'#contacts')
            ->with('module_status', __('partners::contacts.flash.updated'));
    }

    public function destroy(Request $request, RemoveContact $remove, string $partner, string $contact): RedirectResponse
    {
        $model = $this->findPartner($request, $partner);
        $this->authorizeUpdate($request, $model);
        $contactModel = $this->findContact($request, $model, $contact);

        try {
            $remove->handle($model, $contactModel, Actor::fromRequest($request));
        } catch (PartnerRuleViolation $e) {
            return $this->archivedRedirect($model);
        }

        return redirect()->to(route('partners.show', $model->id).'#contacts')
            ->with('module_status', __('partners::contacts.flash.deleted'));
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

    private function archivedRedirect(Partner $partner): RedirectResponse
    {
        return redirect()->to(route('partners.show', $partner->id).'#contacts')
            ->withErrors(['status' => __('partners::partners.errors.archived')]);
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }
}

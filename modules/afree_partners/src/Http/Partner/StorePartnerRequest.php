<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Partner;

use Afree\Partners\Security\PartnersGate;

/**
 * Concepts POO / PHP utilisés :
 * - Redéfinition (override) : prepareForValidation() et authorize() remplacent les méthodes de la classe parente.
 * - Injection de méthode : Laravel fournit PartnersGate en paramètre de authorize() grâce au conteneur.
 */
final class StorePartnerRequest extends PartnerRequest
{
    /**
     * Pour l'API : si aucun rôle n'est envoyé, le rôle de l'adresse (clients ou fournisseurs) est coché.
     * Le formulaire web envoie toujours les deux cases (valeur cachée 0), donc ce défaut ne masque
     * jamais l'erreur « au moins un rôle ».
     */
    protected function prepareForValidation(): void
    {
        if (! $this->has('is_customer') && ! $this->has('is_supplier')) {
            $role = $this->route('role');
            $this->merge([$role === 'supplier' ? 'is_supplier' : 'is_customer' => true]);
        }
    }

    public function authorize(PartnersGate $gate): bool
    {
        $roles = $this->requestedRoles();

        // Sans rôle, on laisse la validation répondre 422 plutôt que 403.
        return $roles === [] || $gate->allowsAll((int) $this->user()->id, $this->organizationId(), 'create', $roles);
    }
}

<?php

declare(strict_types=1);

namespace Afree\Hr\Http\Requests;

use Afree\Hr\Security\HrGate;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Concepts POO / PHP utilisés :
 * - Classe abstraite : la base commune des validations du module ; chaque fille dit seulement
 *   quel droit elle exige (permission()) et quelles règles elle applique (rules()).
 * - authorize() est appelé par Laravel avant la validation : une personne sans droit reçoit
 *   une erreur 403 sans que ses données soient examinées.
 *
 * Base des validations de l'API des ressources humaines.
 */
abstract class HrFormRequest extends FormRequest
{
    /** Code du droit exigé pour cette opération, par exemple hr.department.create. */
    abstract protected function permission(): string;

    public function authorize(): bool
    {
        $user = $this->user();
        $organizationId = $this->attributes->get('organization_id');

        if ($user === null || ! is_string($organizationId) || $organizationId === '') {
            return false;
        }

        return app(HrGate::class)->allows((int) $user->getAuthIdentifier(), $organizationId, $this->permission());
    }
}
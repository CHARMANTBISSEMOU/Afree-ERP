<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Partner;

use Afree\Partners\Application\Partner\PartnerInput;
use Afree\Partners\Application\Referential\UserDirectoryGateway;
use Afree\Partners\Domain\Partner\PartnerKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Règles communes à la création et à la modification d'une fiche.
 *
 * Concepts POO / PHP utilisés :
 * - FormRequest Laravel : objet qui valide et autorise la requête avant le contrôleur ; en cas d'échec il répond 422 ou 403 tout seul.
 * - Classe abstraite partagée : StorePartnerRequest et UpdatePartnerRequest héritent des mêmes règles (pas de duplication).
 * - Méthode protégée : requestedRoles() et organizationId() servent aux classes filles mais ne font pas partie de l'interface publique.
 * - Callable : after() renvoie des fonctions exécutées après les règles, pour les contrôles qui portent sur plusieurs champs.
 */
abstract class PartnerRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::enum(PartnerKind::class)],
            'name' => ['required', 'string', 'max:190'],
            'trade_name' => ['nullable', 'string', 'max:190'],
            'is_customer' => ['sometimes', 'boolean'],
            'is_supplier' => ['sometimes', 'boolean'],
            'tax_id' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'string', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+().\s-]{6,40}$/'],
            'website' => ['nullable', 'string', 'url:http,https', 'max:190'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'sales_rep_user_id' => ['nullable', 'integer', 'min:1'],
            'customer_billing_email' => ['exclude_unless:is_customer,true,1', 'nullable', 'string', 'email', 'max:190'],
            'supplier_order_email' => ['exclude_unless:is_supplier,true,1', 'nullable', 'string', 'email', 'max:190'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $this->boolean('is_customer') && ! $this->boolean('is_supplier')) {
                $validator->errors()->add('roles', __('partners::partners.errors.role_required'));
            }

            if ($this->filled('sales_rep_user_id') && ! $validator->errors()->has('sales_rep_user_id')) {
                $directory = app(UserDirectoryGateway::class);
                $orgId = $this->organizationId();
                if ($directory->isAvailable($orgId) && ! $directory->existsInOrganization($orgId, (int) $this->input('sales_rep_user_id'))) {
                    $validator->errors()->add('sales_rep_user_id', __('partners::sales_rep.errors.invalid'));
                }
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return collect(array_keys($this->rules()))
            ->mapWithKeys(fn (string $field) => [$field => __('partners::partners.fields.'.$field)])
            ->all();
    }

    public function toInput(): PartnerInput
    {
        $data = $this->validated();
        if (! app(UserDirectoryGateway::class)->isAvailable($this->organizationId())) {
            unset($data['sales_rep_user_id']);
        }

        return PartnerInput::fromArray($data);
    }

    /** @return list<string> rôles demandés dans la saisie */
    protected function requestedRoles(): array
    {
        return array_values(array_filter([
            $this->boolean('is_customer') ? 'customer' : null,
            $this->boolean('is_supplier') ? 'supplier' : null,
        ]));
    }

    protected function organizationId(): string
    {
        return (string) $this->attributes->get('organization_id');
    }
}

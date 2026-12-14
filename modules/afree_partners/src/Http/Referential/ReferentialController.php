<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Referential;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Referential\EnsureDefaultPaymentTerms;
use Afree\Partners\Application\Referential\SaveCategory;
use Afree\Partners\Application\Referential\SavePaymentTerm;
use Afree\Partners\Domain\Referential\PartnerCategory;
use Afree\Partners\Domain\Referential\PaymentTerm;
use Afree\Partners\Domain\Referential\ReferentialRuleViolation;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Contrôleur web mince pour les réglages du module Partenaires (catégories & conditions de paiement, tâche B4).
 */
final class ReferentialController
{
    public function __construct(private readonly PartnersGate $gate) {}

    public function index(Request $request, EnsureDefaultPaymentTerms $ensureDefaults): View
    {
        $this->authorizeManage($request);
        $org = $this->org($request);

        // Garantit la présence des conditions par défaut (comptant, 30 j, 60 j) si aucune n'existe encore.
        if (! PaymentTerm::query()->forOrganization($org)->exists()) {
            $ensureDefaults->handle($org, (int) $request->user()->id);
        }

        return view('partners::referentiels.index', [
            'categories' => PartnerCategory::query()->forOrganization($org)->orderBy('name')->get(),
            'paymentTerms' => PaymentTerm::query()->forOrganization($org)->orderBy('days')->orderBy('code')->get(),
        ]);
    }

    public function storeCategory(CategoryRequest $request, SaveCategory $save): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $request->validated();

        try {
            $save->create((string) $data['name'], (bool) ($data['is_active'] ?? true), Actor::fromRequest($request));
        } catch (ReferentialRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $this->errorMessage($e)]);
        }

        return redirect()->route('partners.referentials.index')
            ->with('module_status', __('partners::referentials.flash.category_created'));
    }

    public function updateCategory(CategoryRequest $request, SaveCategory $save, string $category): RedirectResponse
    {
        $this->authorizeManage($request);
        $model = PartnerCategory::query()->forOrganization($this->org($request))->findOrFail($category);
        $data = $request->validated();

        try {
            $save->update($model, (string) $data['name'], (bool) ($data['is_active'] ?? false), Actor::fromRequest($request));
        } catch (ReferentialRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $this->errorMessage($e)]);
        }

        return redirect()->route('partners.referentials.index')
            ->with('module_status', __('partners::referentials.flash.category_updated'));
    }

    public function storePaymentTerm(PaymentTermRequest $request, SavePaymentTerm $save): RedirectResponse
    {
        $this->authorizeManage($request);
        $data = $request->validated();

        try {
            $save->create(
                (string) $data['code'],
                (string) $data['label'],
                (int) $data['days'],
                (bool) ($data['is_active'] ?? true),
                Actor::fromRequest($request),
            );
        } catch (ReferentialRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $this->errorMessage($e)]);
        }

        return redirect()->route('partners.referentials.index')
            ->with('module_status', __('partners::referentials.flash.payment_term_created'));
    }

    public function updatePaymentTerm(PaymentTermRequest $request, SavePaymentTerm $save, string $paymentTerm): RedirectResponse
    {
        $this->authorizeManage($request);
        $model = PaymentTerm::query()->forOrganization($this->org($request))->findOrFail($paymentTerm);
        $data = $request->validated();

        try {
            $save->update(
                $model,
                (string) $data['code'],
                (string) $data['label'],
                (int) $data['days'],
                (bool) ($data['is_active'] ?? false),
                Actor::fromRequest($request),
            );
        } catch (ReferentialRuleViolation $e) {
            return back()->withInput()->withErrors([$e->field => $this->errorMessage($e)]);
        }

        return redirect()->route('partners.referentials.index')
            ->with('module_status', __('partners::referentials.flash.payment_term_updated'));
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless(
            $this->gate->allows((int) $request->user()->id, $this->org($request), 'partners.settings.manage'),
            403
        );
    }

    private function errorMessage(ReferentialRuleViolation $e): string
    {
        return __('partners::referentials.errors.'.substr($e->errorCode, strlen('partners.')));
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }
}

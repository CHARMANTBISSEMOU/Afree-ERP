<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Referential;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Referential\SaveCategory;
use Afree\Partners\Application\Referential\SavePaymentTerm;
use Afree\Partners\Domain\Referential\PartnerCategory;
use Afree\Partners\Domain\Referential\PaymentTerm;
use Afree\Partners\Domain\Referential\ReferentialRuleViolation;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Contrôleur API REST pour /api/v1/partners/categories et /api/v1/partners/payment-terms (tâche B4).
 */
final class ReferentialApiController
{
    public function __construct(private readonly PartnersGate $gate) {}

    public function indexCategories(Request $request): JsonResponse
    {
        $this->authorizeRead($request);
        $items = PartnerCategory::query()
            ->forOrganization($this->org($request))
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => CategoryResource::collection($items)->resolve($request),
            'meta' => ['total' => $items->count()],
        ]);
    }

    public function storeCategory(CategoryRequest $request, SaveCategory $save): JsonResponse
    {
        $this->authorizeManage($request);
        $data = $request->validated();

        try {
            $category = $save->create((string) $data['name'], (bool) ($data['is_active'] ?? true), Actor::fromRequest($request));
        } catch (ReferentialRuleViolation $e) {
            return $this->problem($e);
        }

        return response()->json([
            'data' => (new CategoryResource($category))->resolve($request),
            'meta' => [],
        ], 201)->header('Location', '/api/v1/partners/categories/'.$category->id);
    }

    public function updateCategory(CategoryRequest $request, SaveCategory $save, string $category): JsonResponse
    {
        $this->authorizeManage($request);
        $model = PartnerCategory::query()->forOrganization($this->org($request))->findOrFail($category);
        $data = $request->validated();

        try {
            $updated = $save->update($model, (string) $data['name'], (bool) ($data['is_active'] ?? $model->is_active), Actor::fromRequest($request));
        } catch (ReferentialRuleViolation $e) {
            return $this->problem($e);
        }

        return response()->json([
            'data' => (new CategoryResource($updated))->resolve($request),
            'meta' => [],
        ]);
    }

    public function indexPaymentTerms(Request $request): JsonResponse
    {
        $this->authorizeRead($request);
        $items = PaymentTerm::query()
            ->forOrganization($this->org($request))
            ->orderBy('days')
            ->orderBy('code')
            ->get();

        return response()->json([
            'data' => PaymentTermResource::collection($items)->resolve($request),
            'meta' => ['total' => $items->count()],
        ]);
    }

    public function storePaymentTerm(PaymentTermRequest $request, SavePaymentTerm $save): JsonResponse
    {
        $this->authorizeManage($request);
        $data = $request->validated();

        try {
            $term = $save->create(
                (string) $data['code'],
                (string) $data['label'],
                (int) $data['days'],
                (bool) ($data['is_active'] ?? true),
                Actor::fromRequest($request),
            );
        } catch (ReferentialRuleViolation $e) {
            return $this->problem($e);
        }

        return response()->json([
            'data' => (new PaymentTermResource($term))->resolve($request),
            'meta' => [],
        ], 201)->header('Location', '/api/v1/partners/payment-terms/'.$term->id);
    }

    public function updatePaymentTerm(PaymentTermRequest $request, SavePaymentTerm $save, string $paymentTerm): JsonResponse
    {
        $this->authorizeManage($request);
        $model = PaymentTerm::query()->forOrganization($this->org($request))->findOrFail($paymentTerm);
        $data = $request->validated();

        try {
            $updated = $save->update(
                $model,
                (string) $data['code'],
                (string) $data['label'],
                (int) $data['days'],
                (bool) ($data['is_active'] ?? $model->is_active),
                Actor::fromRequest($request),
            );
        } catch (ReferentialRuleViolation $e) {
            return $this->problem($e);
        }

        return response()->json([
            'data' => (new PaymentTermResource($updated))->resolve($request),
            'meta' => [],
        ]);
    }

    private function authorizeRead(Request $request): void
    {
        $userId = (int) $request->user()->id;
        $org = $this->org($request);
        $allowed = $this->gate->allows($userId, $org, 'partners.settings.manage')
            || $this->gate->allowsAny($userId, $org, 'read', ['customer', 'supplier']);

        abort_unless($allowed, 403);
    }

    private function authorizeManage(Request $request): void
    {
        abort_unless(
            $this->gate->allows((int) $request->user()->id, $this->org($request), 'partners.settings.manage'),
            403
        );
    }

    private function problem(ReferentialRuleViolation $e): JsonResponse
    {
        $key = substr($e->errorCode, strlen('partners.'));

        return response()->json([
            'type' => 'https://afree-erp.dev/errors/'.$key,
            'title' => __('partners::referentials.errors.'.$key),
            'status' => $e->status,
            'code' => $e->errorCode,
        ], $e->status)->header('Content-Type', 'application/problem+json');
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }
}

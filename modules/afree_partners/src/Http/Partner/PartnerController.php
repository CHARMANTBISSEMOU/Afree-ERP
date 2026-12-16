<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Partner;

use Afree\Base\Modules\ModuleLifecycle;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Partner\ArchivePartner;
use Afree\Partners\Application\Partner\CreatePartner;
use Afree\Partners\Application\Partner\PartnerHistory;
use Afree\Partners\Application\Partner\ReactivatePartner;
use Afree\Partners\Application\Partner\UpdatePartner;
use Afree\Partners\Application\Referential\UserDirectoryGateway;
use Afree\Partners\Domain\Partner\DuplicatePartner;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Afree\Partners\Listeners\UnassignDeactivatedSalesRep;
use Afree\Partners\Security\PartnersGate;
use Afree\Partners\Security\PartnersSchema;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Écrans et réponses JSON de la fiche partenaire (tâches A3, A4, A5).
 *
 * Concepts POO / PHP utilisés :
 * - Contrôleur « mince » : il traduit HTTP <-> cas d'usage et ne contient aucune règle métier.
 * - Injection de dépendances : par le constructeur (PartnersGate) et par méthode (CreatePartner $create), résolues par le conteneur.
 * - Types union (View|JsonResponse, DuplicatePartner|PartnerRuleViolation) : un paramètre ou un retour peut être de plusieurs types (PHP 8).
 * - catch multiple (catch (A|B $e)) : un seul bloc traite deux types d'exception.
 * - Déstructuration de tableau ([$code, $field, $status] = …) : affecte plusieurs variables d'un coup.
 * - Méthodes privées (find, can, refuse) : détails internes, factorisés pour éviter la répétition.
 */
final class PartnerController
{
    public function __construct(private readonly PartnersGate $gate) {}

    public function create(Request $request, string $role): View|Response
    {
        abort_unless($this->gate->allows($this->userId($request), $this->org($request), PartnersGate::code($role, 'create')), 403);
        if (! PartnersSchema::canSaveContacts()) {
            return PartnersSchema::unavailable($request);
        }

        return view('partners::fiche.form', [
            'partner' => null,
            'role' => $role,
            'action' => route($role === 'supplier' ? 'partners.suppliers.store' : 'partners.customers.store'),
            'title' => __('partners::partners.create.'.$role),
        ]);
    }

    public function store(StorePartnerRequest $request, CreatePartner $create, string $role): Response
    {
        if (! PartnersSchema::canSaveContacts()) {
            return PartnersSchema::unavailable($request);
        }
        try {
            $partner = $create->handle($request->toInput(), Actor::fromRequest($request));
        } catch (DuplicatePartner|PartnerRuleViolation $e) {
            return $this->refuse($request, $e);
        }
        if ($request->expectsJson()) {
            return (new PartnerResource($partner))->response()->setStatusCode(201)
                ->header('Location', route('partners.show', $partner->id));
        }

        return redirect()->route('partners.show', $partner->id)
            ->with('module_status', __('partners::partners.flash.created', ['reference' => $partner->reference]));
    }

    public function show(Request $request, string $partner, ModuleLifecycle $modules, PartnerHistory $history): View|JsonResponse
    {
        $org = $this->org($request);
        $model = $this->reconcileSalesRep($this->find($request, $partner), $org);
        abort_unless($this->gate->allowsAny($this->userId($request), $org, 'read', $model->roles()), 403);
        if ($request->expectsJson()) {
            return (new PartnerResource($model))->response();
        }

        $directory = app(UserDirectoryGateway::class);
        $showSalesRep = $directory->isAvailable($org);

        $canReadCustomer = $model->is_customer && $this->can($request, 'read', ['customer']);
        $canReadSupplier = $model->is_supplier && $this->can($request, 'read', ['supplier']);
        $userId = $this->userId($request);
        $canStartQuote = $canReadCustomer
            && ! $model->isArchived()
            && Route::has('sales.quotes.create')
            && isset($modules->visible($userId, $org)['afree_sales'])
            && $modules->permitted($userId, $org, 'sales.quote.read')
            && $modules->permitted($userId, $org, 'sales.quote.create');

        return view('partners::fiche.show', [
            'partner' => $model,
            'canReadCustomer' => $canReadCustomer,
            'canStartQuote' => $canStartQuote,
            'canReadSupplier' => $canReadSupplier,
            'history' => $history->forRecord($userId, $org, $model->id, $canReadCustomer, $canReadSupplier),
            'canUpdate' => ! $model->isArchived() && $this->can($request, 'update', $model->roles()),
            'canArchive' => $this->can($request, 'archive', $model->roles()),
            'showSalesRep' => $showSalesRep,
            'salesRep' => $showSalesRep && $model->sales_rep_user_id !== null
                ? $directory->findActiveUser($org, $model->sales_rep_user_id)
                : null,
        ]);
    }

    public function edit(Request $request, string $partner): View|Response
    {
        $org = $this->org($request);
        $model = $this->reconcileSalesRep($this->find($request, $partner), $org);
        abort_unless($this->can($request, 'update', $model->roles()), 403);
        if (! PartnersSchema::canSaveContacts()) {
            return PartnersSchema::unavailable($request);
        }
        if ($model->isArchived()) {
            return redirect()->route('partners.show', $model->id)
                ->withErrors(['status' => __('partners::partners.errors.archived')]);
        }

        return view('partners::fiche.form', [
            'partner' => $model,
            'role' => $model->is_customer ? 'customer' : 'supplier',
            'rolePermissions' => [
                'customer' => $this->can($request, 'update', ['customer']),
                'supplier' => $this->can($request, 'update', ['supplier']),
            ],
            'action' => route('partners.update', $model->id),
            'title' => __('partners::partners.edit.title', ['name' => $model->name]),
        ]);
    }

    public function update(UpdatePartnerRequest $request, UpdatePartner $update, string $partner): Response
    {
        $model = $this->find($request, $partner);
        $input = $request->toInput();
        // Il faut le droit de modifier pour chaque rôle touché : rôles actuels et rôles demandés.
        $roles = array_values(array_unique([...$model->roles(), ...$input->roles()]));
        abort_unless($this->can($request, 'update', $roles), 403);
        if (! PartnersSchema::canSaveContacts()) {
            return PartnersSchema::unavailable($request);
        }
        try {
            $model = $update->handle($model, $input, Actor::fromRequest($request));
        } catch (DuplicatePartner|PartnerRuleViolation $e) {
            return $this->refuse($request, $e);
        }
        if ($request->expectsJson()) {
            return (new PartnerResource($model))->response();
        }

        return redirect()->route('partners.show', $model->id)
            ->with('module_status', __('partners::partners.flash.updated', ['reference' => $model->reference]));
    }

    public function archive(Request $request, ArchivePartner $archive, string $partner): Response
    {
        $model = $this->find($request, $partner);
        abort_unless($this->can($request, 'archive', $model->roles()), 403);
        $model = $archive->handle($model, Actor::fromRequest($request));

        return $this->afterStatusChange($request, $model, 'archived');
    }

    public function reactivate(Request $request, ReactivatePartner $reactivate, string $partner): Response
    {
        $model = $this->find($request, $partner);
        abort_unless($this->can($request, 'archive', $model->roles()), 403);
        $model = $reactivate->handle($model, Actor::fromRequest($request));

        return $this->afterStatusChange($request, $model, 'reactivated');
    }

    private function afterStatusChange(Request $request, Partner $partner, string $flash): Response
    {
        if ($request->expectsJson()) {
            return (new PartnerResource($partner))->response();
        }

        return redirect()->route('partners.show', $partner->id)
            ->with('module_status', __('partners::partners.flash.'.$flash, ['reference' => $partner->reference]));
    }

    /** Recherche toujours limitée à l'organisation courante : une fiche d'une autre entreprise donne 404. */
    private function find(Request $request, string $id): Partner
    {
        return Partner::query()->forOrganization($this->org($request))->findOrFail($id);
    }

    /**
     * Tant que le socle n'émet pas encore systématiquement UserDeactivated lors de la désactivation
     * d'un membre dans base_memberships, vérifie que le responsable affecté est toujours actif.
     */
    private function reconcileSalesRep(Partner $partner, string $organizationId): Partner
    {
        if ($partner->sales_rep_user_id === null) {
            return $partner;
        }

        $directory = app(UserDirectoryGateway::class);
        if (! $directory->isAvailable($organizationId)) {
            return $partner;
        }

        if (! $directory->existsInOrganization($organizationId, $partner->sales_rep_user_id)) {
            app(UnassignDeactivatedSalesRep::class)->unassign($organizationId, $partner->sales_rep_user_id);
            $partner->sales_rep_user_id = null;
        }

        return $partner;
    }

    /** @param list<string> $roles */
    private function can(Request $request, string $action, array $roles): bool
    {
        return $this->gate->allowsAll($this->userId($request), $this->org($request), $action, $roles);
    }

    private function refuse(Request $request, DuplicatePartner|PartnerRuleViolation $e): Response
    {
        [$code, $field, $status] = $e instanceof DuplicatePartner
            ? [DuplicatePartner::CODE, 'tax_id', 409]
            : [$e->errorCode, $e->field, $e->status];
        $message = __('partners::partners.errors.'.substr($code, strlen('partners.')));
        if ($request->expectsJson()) {
            return response()->json(['code' => $code, 'message' => $message, 'errors' => [$field => [$message]]], $status);
        }

        return back()->withInput()->withErrors([$field => $message]);
    }

    private function org(Request $request): string
    {
        return (string) $request->attributes->get('organization_id');
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()->id;
    }
}

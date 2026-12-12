<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Partner;

use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Partner\CreatePartner;
use Afree\Partners\Domain\Partner\DuplicatePartner;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Écrans et réponses JSON de la fiche partenaire (tâche A3 : création et lecture JSON ; écrans en A4, archivage en A5).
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

    public function store(StorePartnerRequest $request, CreatePartner $create, string $role): Response
    {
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

    public function show(Request $request, string $partner): JsonResponse
    {
        $model = $this->find($request, $partner);
        abort_unless($this->gate->allowsAny($this->userId($request), $this->org($request), 'read', $model->roles()), 403);

        // Tâche A3 : lecture JSON seulement ; la page HTML de la fiche arrive avec A4.
        return (new PartnerResource($model))->response();
    }

    /** Recherche toujours limitée à l'organisation courante : une fiche d'une autre entreprise donne 404. */
    private function find(Request $request, string $id): Partner
    {
        return Partner::query()->forOrganization($this->org($request))->findOrFail($id);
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

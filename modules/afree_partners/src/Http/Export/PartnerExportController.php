<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Export;

use Afree\Partners\Application\Export\PartnerExporter;
use Afree\Partners\Http\Listing\PartnerListRequest;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tâche D4 : téléchargement CSV de la liste filtrée, par la page web et par l'API (même contrôleur, deux routes).
 * Il faut le droit de lecture du rôle exporté (partners.customer.read ou partners.supplier.read).
 *
 * Concepts POO / PHP utilisés :
 * - Contrôleur invocable (__invoke) : une classe = une action.
 * - Réutilisation d'une FormRequest existante (PartnerListRequest) : mêmes filtres validés que l'annuaire, aucune règle dupliquée.
 * - Réponse en flux (streamDownload) : le fichier est écrit au fil de la lecture de la base, sans être construit en entier en mémoire.
 * - Journal sans donnée personnelle : seuls l'organisation, l'utilisateur, le rôle et le nombre de lignes sont notés.
 */
final class PartnerExportController
{
    public function __construct(
        private readonly PartnersGate $gate,
        private readonly PartnerExporter $exporter,
    ) {}

    public function __invoke(PartnerListRequest $request, string $role): StreamedResponse
    {
        abort_unless(in_array($role, PartnersGate::ROLES, true), 404);
        $organizationId = (string) $request->attributes->get('organization_id');
        $userId = (int) $request->user()->id;
        abort_unless($this->gate->allows($userId, $organizationId, PartnersGate::code($role, 'read')), 403);

        $filters = $request->filters();
        $count = $this->exporter->query($organizationId, $role, $filters)->count();
        // Trop de fiches pour un seul fichier : l'utilisateur doit affiner ses filtres.
        abort_if($count > $this->exporter->maxRows(), 422);

        Log::info('partners.export', ['organization_id' => $organizationId, 'user_id' => $userId, 'role' => $role, 'rows' => $count]);

        return response()->streamDownload(function () use ($organizationId, $role, $filters): void {
            $stream = fopen('php://output', 'wb');
            $this->exporter->write($stream, $organizationId, $role, $filters);
            fclose($stream);
        }, $this->exporter->filename($role), ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

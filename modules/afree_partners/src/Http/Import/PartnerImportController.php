<?php

declare(strict_types=1);

namespace Afree\Partners\Http\Import;

use Afree\Partners\Application\Import\CsvReadException;
use Afree\Partners\Application\Import\ImportAlreadyConfirmed;
use Afree\Partners\Application\Import\ImportFileMissing;
use Afree\Partners\Application\Import\ImportFileStore;
use Afree\Partners\Application\Import\ImportResult;
use Afree\Partners\Application\Import\ImportRowOutcome;
use Afree\Partners\Application\Import\RowError;
use Afree\Partners\Application\Import\RunImport;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Domain\Import\PartnerImport;
use Afree\Partners\Security\PartnersGate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tâche D3 : API d'import CSV. Contrôleur mince : droits et validation ici, tout le travail dans RunImport.
 *   POST /api/v1/partners/import                 envoie le fichier (dry_run=1 : aperçu seulement)
 *   POST /api/v1/partners/import/{id}/confirm    importe pour de bon un aperçu
 *   GET  /api/v1/partners/import/{id}/errors     télécharge le fichier d'erreurs (auteur seulement)
 *
 * Concepts POO / PHP utilisés :
 * - Injection de dépendances : RunImport, ImportFileStore et PartnersGate arrivent par le constructeur.
 * - abort_unless / abort_if : arrêtent la requête avec un code HTTP (403, 404, 409, 410), transformé en problem+json par le middleware ApiProblemResponses.
 * - Exception de validation (ValidationException) : une erreur du fichier lui-même devient un 422 « paramètres invalides ».
 * - Méthodes privées : find() regroupe la recherche et les contrôles d'accès communs à confirm() et errors().
 */
final class PartnerImportController
{
    public function __construct(
        private readonly RunImport $import,
        private readonly ImportFileStore $files,
        private readonly PartnersGate $gate,
    ) {}

    /** Page web d'import réservée aux clients de l'organisation active. */
    public function page(Request $request): View
    {
        $actor = Actor::fromRequest($request);
        $this->authorizeRun($actor);
        abort_unless($this->gate->allows($actor->userId, $actor->organizationId, PartnersGate::code('customer', 'create')), 403);

        return view('partners::import.customers', [
            'uploadUrl' => route('partners.api.import.customers.store'),
            'confirmUrl' => route('partners.api.import.customers.confirm', ['import' => '__IMPORT_ID__']),
            'templateUrl' => route('partners.customers.import.template'),
        ]);
    }

    /** Télécharge le modèle CSV livré avec le module. */
    public function template(Request $request)
    {
        $actor = Actor::fromRequest($request);
        $this->authorizeRun($actor);
        abort_unless($this->gate->allows($actor->userId, $actor->organizationId, PartnersGate::code('customer', 'create')), 403);

        return response()->download(dirname(__DIR__, 3).'/resources/templates/partners_customers_import_modele.csv', 'modele-import-clients.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /** Aperçu CSV limité au rôle client pour l'écran web. */
    public function storeCustomers(Request $request): JsonResponse
    {
        $actor = Actor::fromRequest($request);
        $this->authorizeCustomerImport($actor);
        $request->merge(['dry_run' => true]);

        return $this->upload($request, $actor, ['customer']);
    }

    /** Confirmation de l'aperçu client : aucun rôle fournisseur ne peut être créé par ce parcours. */
    public function confirmCustomers(Request $request, string $import): JsonResponse
    {
        $actor = Actor::fromRequest($request);
        $this->authorizeCustomerImport($actor);
        $request->validate(['allow_possible_duplicates' => ['sometimes', 'boolean']]);
        $entry = $this->find($actor, $import);
        abort_unless($entry->status === PartnerImport::PREVIEWED, 409);

        try {
            $result = $this->import->confirm($entry, $actor, ['customer'], $request->boolean('allow_possible_duplicates'));
        } catch (ImportAlreadyConfirmed) {
            abort(409);
        } catch (ImportFileMissing) {
            abort(410);
        }

        return response()->json(['data' => $this->present($result)]);
    }

    public function store(Request $request): JsonResponse
    {
        $actor = Actor::fromRequest($request);
        $this->authorizeRun($actor);
        return $this->upload($request, $actor, $this->creatableRoles($actor));
    }

    /** @param list<string> $roles */
    private function upload(Request $request, Actor $actor, array $roles): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file'],
            'dry_run' => ['sometimes', 'boolean'],
            'allow_possible_duplicates' => ['sometimes', 'boolean'],
        ]);
        $file = $request->file('file');

        try {
            $result = $this->import->upload(
                $actor,
                (string) $file->getRealPath(),
                $file->getClientOriginalName(),
                $roles,
                $request->boolean('dry_run'),
                $request->boolean('allow_possible_duplicates'),
            );
        } catch (CsvReadException $error) {
            throw ValidationException::withMessages(['file' => [$error->getMessage()]]);
        }

        return response()->json(['data' => $this->present($result)], $result->report->dryRun ? 200 : 201);
    }

    public function confirm(Request $request, string $import): JsonResponse
    {
        $actor = Actor::fromRequest($request);
        $this->authorizeRun($actor);
        $request->validate(['allow_possible_duplicates' => ['sometimes', 'boolean']]);
        $entry = $this->find($actor, $import);
        abort_unless($entry->status === PartnerImport::PREVIEWED, 409);

        try {
            $result = $this->import->confirm($entry, $actor, $this->creatableRoles($actor), $request->boolean('allow_possible_duplicates'));
        } catch (ImportAlreadyConfirmed) {
            // Confirmation simultanée : une autre requête a importé l'aperçu entre le contrôle ci-dessus et le verrou.
            abort(409);
        } catch (ImportFileMissing) {
            abort(410);
        }

        return response()->json(['data' => $this->present($result)]);
    }

    public function errors(Request $request, string $import): StreamedResponse
    {
        $actor = Actor::fromRequest($request);
        $entry = $this->find($actor, $import);
        abort_unless($this->files->hasErrors($entry), 404);

        return $this->files->downloadErrors($entry);
    }

    private function authorizeRun(Actor $actor): void
    {
        abort_unless($this->gate->allows($actor->userId, $actor->organizationId, PartnersGate::code('import', 'run')), 403);
    }

    private function authorizeCustomerImport(Actor $actor): void
    {
        $this->authorizeRun($actor);
        abort_unless($this->gate->allows($actor->userId, $actor->organizationId, PartnersGate::code('customer', 'create')), 403);
    }

    /** Un import d'une autre organisation répond 404 ; celui d'un autre utilisateur de la même organisation répond 403. */
    private function find(Actor $actor, string $id): PartnerImport
    {
        $entry = Str::isUuid($id) ? PartnerImport::query()->forOrganization($actor->organizationId)->find($id) : null;
        abort_if($entry === null, 404);
        abort_unless($entry->user_id === $actor->userId, 403);

        return $entry;
    }

    /** @return list<string> */
    private function creatableRoles(Actor $actor): array
    {
        return array_values(array_filter(
            PartnersGate::ROLES,
            fn (string $role): bool => $this->gate->allows($actor->userId, $actor->organizationId, PartnersGate::code($role, 'create')),
        ));
    }

    /** @return array<string, mixed> */
    private function present(ImportResult $result): array
    {
        $import = $result->import;

        return [
            'id' => $import->id,
            'file_name' => $import->file_name,
            'status' => $import->status,
            'dry_run' => $result->report->dryRun,
            'total_rows' => $import->total_rows,
            'created_rows' => $import->created_rows,
            'skipped_rows' => $import->skipped_rows,
            'failed_rows' => $import->failed_rows,
            'errors_url' => $result->hasErrorFile ? route('partners.api.import.errors', $import->id) : null,
            'rows' => array_map(static fn (ImportRowOutcome $row): array => [
                'line' => $row->line,
                'name' => $row->name,
                'status' => $row->status,
                'reference' => $row->reference,
                'errors' => array_map(static fn (RowError $error): array => [
                    'field' => $error->field,
                    'code' => $error->code,
                    'context' => $error->context,
                ], $row->errors),
            ], $result->report->rows),
        ];
    }
}

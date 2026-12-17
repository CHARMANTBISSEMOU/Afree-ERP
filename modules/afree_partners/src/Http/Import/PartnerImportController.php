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

    /** Aperçu et confirmation dans l’annuaire du rôle sélectionné. */
    public function page(Request $request, string $role = 'customer'): View
    {
        $this->authorizeRoleImport(Actor::fromRequest($request), $role);
        $section = $role === 'supplier' ? 'suppliers' : 'customers';

        return view('partners::import.directory', [
            'supplier' => $role === 'supplier',
            'listUrl' => route('partners.'.$section.'.index'),
            'uploadUrl' => route('partners.api.import.'.$section.'.store'),
            'confirmUrl' => route('partners.api.import.'.$section.'.confirm', ['import' => '__IMPORT_ID__']),
            'templateUrl' => route('partners.'.$section.'.import.template'),
        ]);
    }

    /** Télécharge un modèle dont les indicateurs correspondent à l’annuaire. */
    public function template(Request $request, string $role = 'customer')
    {
        $this->authorizeRoleImport(Actor::fromRequest($request), $role);
        if ($role === 'supplier') {
            return response()->streamDownload(static function (): void {
                echo "name;kind;is_customer;is_supplier;email;notes\r\n";
                echo "Coopérative Démo;company;0;1;fournisseur@example.invalid;Exemple à remplacer\r\n";
            }, 'modele-import-fournisseurs.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        return response()->download(dirname(__DIR__, 3).'/resources/templates/partners_customers_import_modele.csv', 'modele-import-clients.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function storeCustomers(Request $request): JsonResponse
    {
        return $this->previewRole($request, 'customer');
    }

    public function storeSuppliers(Request $request): JsonResponse
    {
        return $this->previewRole($request, 'supplier');
    }

    private function previewRole(Request $request, string $role): JsonResponse
    {
        $actor = Actor::fromRequest($request);
        $this->authorizeRoleImport($actor, $role);
        $request->merge(['dry_run' => true]);

        return $this->upload($request, $actor, [$role]);
    }

    public function confirmCustomers(Request $request, string $import): JsonResponse
    {
        return $this->confirmRole($request, $import, 'customer');
    }

    public function confirmSuppliers(Request $request, string $import): JsonResponse
    {
        return $this->confirmRole($request, $import, 'supplier');
    }

    private function confirmRole(Request $request, string $import, string $role): JsonResponse
    {
        $actor = Actor::fromRequest($request);
        $this->authorizeRoleImport($actor, $role);
        $request->validate(['allow_possible_duplicates' => ['sometimes', 'boolean']]);
        $entry = $this->find($actor, $import);
        abort_unless($entry->status === PartnerImport::PREVIEWED, 409);

        try {
            $result = $this->import->confirm($entry, $actor, [$role], $request->boolean('allow_possible_duplicates'));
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

    private function authorizeRoleImport(Actor $actor, string $role): void
    {
        $this->authorizeRun($actor);
        abort_unless($this->gate->allows($actor->userId, $actor->organizationId, PartnersGate::code($role, 'create')), 403);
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

<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use Afree\Partners\Application\Duplicates\DuplicateCandidate;
use Afree\Partners\Application\Duplicates\DuplicateDetector;
use Afree\Partners\Application\Duplicates\DuplicateEntry;
use Afree\Partners\Application\Duplicates\DuplicateIndex;
use Afree\Partners\Application\Partner\Actor;
use Afree\Partners\Application\Partner\CreatePartner;
use Afree\Partners\Application\Partner\PartnerInput;
use Afree\Partners\Domain\Partner\DuplicatePartner;
use Afree\Partners\Domain\Partner\Partner;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;

/**
 * Tâche D3 : importe les lignes d'un CSV déjà lu (CsvReader, D1) en créant des fiches (CreatePartner, A3).
 * Chaque ligne est traitée seule : une ligne invalide n'empêche pas les autres d'être enregistrées.
 *
 * Ordre des contrôles pour chaque ligne :
 *  1. règles de la ligne (ImportRowValidator) ;                         échec -> refusée
 *  2. droit de créer chaque rôle demandé (client / fournisseur) ;        échec -> refusée
 *  3. identifiant fiscal déjà pris (en base OU plus haut dans le fichier) ; échec -> refusée
 *  4. doublon possible (e-mail, téléphone, nom proche, DuplicateIndex) ;  échec -> mise de côté
 *  5. création (ou simple comptage pour un aperçu).
 *
 * Concepts POO / PHP utilisés :
 * - Injection de dépendances : validateur, détecteur et cas d'usage de création arrivent par le constructeur.
 * - Passage par référence (array &$taxIds) : la liste des identifiants fiscaux déjà vus grandit pendant la boucle.
 * - try / catch multiple : les exceptions métier de CreatePartner deviennent des lignes de rapport, pas des plantages.
 * - Objet partagé (DuplicateIndex) : en PHP un objet est passé « par poignée », donc les fiches ajoutées dans la boucle servent aux lignes suivantes.
 */
final class PartnerImporter
{
    public function __construct(
        private readonly ImportRowValidator $validator,
        private readonly DuplicateDetector $detector,
        private readonly CreatePartner $create,
    ) {}

    /**
     * @param  list<string>  $creatableRoles  rôles que l'utilisateur peut créer : 'customer' et/ou 'supplier'
     * @param  bool  $dryRun  aperçu : rien n'est enregistré
     * @param  bool  $allowPossibleDuplicates  créer aussi les lignes qui ressemblent à une fiche existante
     */
    public function import(Actor $actor, CsvDocument $document, array $creatableRoles, bool $dryRun = false, bool $allowPossibleDuplicates = false): ImportReport
    {
        $index = $this->detector->indexFor($actor->organizationId);
        $taxIds = array_flip(
            Partner::query()->forOrganization($actor->organizationId)->whereNotNull('tax_id')->pluck('tax_id')->all(),
        );

        $outcomes = [];
        foreach ($document->rows as $row) {
            $outcomes[] = $this->processRow($actor, $row, $creatableRoles, $dryRun, $allowPossibleDuplicates, $index, $taxIds);
        }

        return new ImportReport($dryRun, $outcomes);
    }

    /**
     * @param  list<string>  $creatableRoles
     * @param  array<string, int>  $taxIds
     */
    private function processRow(Actor $actor, CsvRow $row, array $creatableRoles, bool $dryRun, bool $allowPossibleDuplicates, DuplicateIndex $index, array &$taxIds): ImportRowOutcome
    {
        $name = $row->get('name');
        $validation = $this->validator->validate($row);
        if (! $validation->isValid()) {
            return $this->failed($row->line, $name, $validation->errors);
        }
        $input = $validation->input;

        $forbidden = array_values(array_diff($input->roles(), $creatableRoles));
        if ($forbidden !== []) {
            return $this->failed($row->line, $name, [new RowError('roles', 'forbidden', implode(',', $forbidden))]);
        }

        if ($input->taxId !== null && isset($taxIds[$input->taxId])) {
            return $this->failed($row->line, $name, [new RowError('tax_id', 'duplicate_tax_id')]);
        }

        $matches = $index->find(DuplicateCandidate::of($input->name, $input->email, $input->phone), null, 1);
        if ($matches !== [] && ! $allowPossibleDuplicates) {
            return new ImportRowOutcome($row->line, $name, ImportRowOutcome::SKIPPED, [new RowError('row', 'possible_duplicate', $matches[0]->entry->reference)]);
        }

        if ($dryRun) {
            $this->remember($index, $taxIds, $input, 'ligne:'.$row->line, 'ligne '.$row->line);

            return new ImportRowOutcome($row->line, $name, ImportRowOutcome::CREATED);
        }

        try {
            $partner = $this->create->handle($input, $actor);
        } catch (DuplicatePartner) {
            // Course perdue : la fiche fiscale a été créée entre notre lecture et notre écriture.
            return $this->failed($row->line, $name, [new RowError('tax_id', 'duplicate_tax_id')]);
        } catch (PartnerRuleViolation $violation) {
            return $this->failed($row->line, $name, [new RowError($violation->field, $violation->errorCode)]);
        }
        $this->remember($index, $taxIds, $input, $partner->id, $partner->reference);

        return new ImportRowOutcome($row->line, $name, ImportRowOutcome::CREATED, [], $partner->reference);
    }

    /**
     * Les lignes créées servent de référence aux lignes suivantes (doublon à l'intérieur du fichier).
     *
     * @param  array<string, int>  $taxIds
     */
    private function remember(DuplicateIndex $index, array &$taxIds, PartnerInput $input, string $id, string $reference): void
    {
        $index->add(DuplicateEntry::make($id, $reference, $input->name, 'active', $input->roles(), $input->email, $input->phone));
        if ($input->taxId !== null) {
            $taxIds[$input->taxId] = 1;
        }
    }

    /** @param list<RowError> $errors */
    private function failed(int $line, string $name, array $errors): ImportRowOutcome
    {
        return new ImportRowOutcome($line, $name, ImportRowOutcome::FAILED, $errors);
    }
}

<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Duplicates;

/**
 * Une fiche qui ressemble au candidat, avec les raisons de la ressemblance.
 *
 * Concepts POO / PHP utilisés :
 * - final readonly class : résultat figé, lu par la vue et par le rapport d'import.
 * - Constantes de classe : les trois raisons possibles ont un nom unique, repris dans les traductions.
 */
final readonly class DuplicateMatch
{
    public const EMAIL = 'email';

    public const PHONE = 'phone';

    public const NAME = 'name';

    /** @param list<string> $reasons parmi EMAIL, PHONE, NAME (dans cet ordre) */
    public function __construct(
        public DuplicateEntry $entry,
        public array $reasons,
    ) {}
}

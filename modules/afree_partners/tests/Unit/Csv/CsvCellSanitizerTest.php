<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Unit\Csv;

use Afree\Partners\Application\Csv\CsvCellSanitizer;
use PHPUnit\Framework\TestCase;

/** Neutralisation des cellules dangereuses pour Excel.
 *
 * Concepts POO / PHP utilisés :
 * - Test d'une méthode statique pure : aucune préparation, on compare l'entrée et la sortie.
 */
final class CsvCellSanitizerTest extends TestCase
{
    public function test_dangerous_first_characters_get_an_apostrophe(): void
    {
        foreach (['=SUM(A1)', '+33', '-1', '@cmd', "\tcell", "\rcell"] as $cell) {
            $this->assertSame("'".$cell, CsvCellSanitizer::neutralize($cell));
        }
    }

    public function test_normal_cells_are_untouched(): void
    {
        foreach (['', 'École Acacias', 'a=b', '12-3', ' =espace', "'déjà"] as $cell) {
            $this->assertSame($cell, CsvCellSanitizer::neutralize($cell));
        }
    }
}

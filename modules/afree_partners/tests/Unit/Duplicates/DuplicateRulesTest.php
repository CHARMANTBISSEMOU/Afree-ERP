<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Unit\Duplicates;

use Afree\Partners\Domain\Duplicates\DuplicateRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Tâche D2 : règles de rapprochement, sans base de données.
 *
 * Concepts POO / PHP utilisés :
 * - Fournisseur de données (#[DataProvider]) : le même test est rejoué pour chaque cas listé.
 * - yield : la méthode renvoie les cas un par un (générateur), avec un nom lisible pour chacun.
 */
final class DuplicateRulesTest extends TestCase
{
    public function test_email_is_trimmed_lowercased_and_empty_becomes_null(): void
    {
        $this->assertSame('a@b.cm', DuplicateRules::normalizeEmail('  A@B.CM '));
        $this->assertNull(DuplicateRules::normalizeEmail('   '));
        $this->assertNull(DuplicateRules::normalizeEmail(null));
    }

    /** @return iterable<string, array{?string, ?string}> */
    public static function phones(): iterable
    {
        yield 'local avec espaces' => ['600 00 00 01', '600000001'];
        yield 'indicatif +237' => ['+237 600 00 00 01', '600000001'];
        yield 'indicatif 00237' => ['00237600000001', '600000001'];
        yield 'points et tirets' => ['(237) 600-00.00.01', '600000001'];
        yield 'numéro fixe court' => ['222 22 22', '2222222'];
        yield 'trop court' => ['12345', null];
        yield 'sans chiffre' => ['n/a', null];
        yield 'null' => [null, null];
    }

    #[DataProvider('phones')]
    public function test_phone_key_ignores_format_and_country_code(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, DuplicateRules::phoneKey($input));
    }

    /** @return iterable<string, array{?string, string}> */
    public static function names(): iterable
    {
        yield 'accents et casse' => ['  École Les ACACIAS ', 'ecole acacias'];
        yield 'forme juridique' => ['Papeterie Centrale SARL', 'papeterie centrale'];
        yield 'ponctuation et et' => ['Dupont & Fils, S.A.', 'dupont fils'];
        yield 'apostrophe' => ['L’Atelier d’Art', 'atelier art'];
        yield 'seulement des mots vides' => ['La SA', 'la sa'];
        yield 'vide' => ['   ', ''];
        yield 'null' => [null, ''];
    }

    #[DataProvider('names')]
    public function test_name_is_normalized(?string $input, string $expected): void
    {
        $this->assertSame($expected, DuplicateRules::normalizeName($input));
    }

    /** @return iterable<string, array{string, string, bool}> */
    public static function closeNames(): iterable
    {
        yield 'identiques après nettoyage' => ['École Les Acacias', 'Ecole acacias SARL', true];
        yield 'ordre des mots inversé' => ['Marie Ngono', 'Ngono Marie', true];
        yield 'une lettre de différence' => ['Acacias', 'Acacia', true];
        yield 'lettres inversées' => ['Papeterie Centrale', 'Papeterie Centrael', true];
        yield 'noms différents' => ['Papeterie Centrale', 'Garage Moderne', false];
        yield 'trop courts pour être approximatifs' => ['Sodi', 'Sodo', false];
        yield 'trop de différences' => ['Alpha Trading', 'Omega Trading', false];
        yield 'un nom vide ne ressemble à rien' => ['', '', false];
    }

    #[DataProvider('closeNames')]
    public function test_names_are_close(string $a, string $b, bool $expected): void
    {
        $this->assertSame($expected, DuplicateRules::namesAreClose(DuplicateRules::normalizeName($a), DuplicateRules::normalizeName($b)));
    }

    public function test_allowed_distance_grows_with_length_up_to_three(): void
    {
        $this->assertSame(1, DuplicateRules::allowedDistance(5));
        $this->assertSame(1, DuplicateRules::allowedDistance(15));
        $this->assertSame(2, DuplicateRules::allowedDistance(16));
        $this->assertSame(3, DuplicateRules::allowedDistance(100));
    }
}

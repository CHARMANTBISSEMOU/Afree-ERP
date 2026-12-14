<?php

declare(strict_types=1);

namespace Afree\Partners\Tests\Unit\Partner;

use Afree\Partners\Domain\Partner\PartnerRules;
use Afree\Partners\Domain\Partner\PartnerRuleViolation;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Tâche A3 : règles pures (identifiant fiscal, rôles, référence).
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : la classe de test hérite de Tests\TestCase (application Laravel démarrée) puis de PHPUnit\Framework\TestCase.
 * - Traits RefreshDatabase et PartnersTestHelpers : base vide pour chaque test et méthodes d'aide partagées.
 * - setUp() : redéfinition appelée avant chaque test ; parent::setUp() doit être appelé en premier.
 * - Chaque méthode test_… est un scénario indépendant ; les assert…() comparent le résultat obtenu au résultat attendu.
 */
final class PartnerRulesTest extends TestCase
{
    /** @return iterable<string, array{?string, ?string}> */
    public static function taxIds(): iterable
    {
        yield 'null' => [null, null];
        yield 'vide' => ['', null];
        yield 'espaces seuls' => ["  \t ", null];
        yield 'minuscules et espaces' => ['  m0123456789x ', 'M0123456789X'];
        yield 'accents' => ['é12', 'É12'];
        yield 'espaces internes conservés' => ['ab 12', 'AB 12'];
    }

    #[DataProvider('taxIds')]
    public function test_tax_id_is_normalized(?string $input, ?string $expected): void
    {
        $this->assertSame($expected, PartnerRules::normalizeTaxId($input));
    }

    public function test_at_least_one_role_is_required(): void
    {
        PartnerRules::assertHasRole(true, false);
        PartnerRules::assertHasRole(false, true);
        PartnerRules::assertHasRole(true, true);
        try {
            PartnerRules::assertHasRole(false, false);
            $this->fail('Une fiche sans rôle doit être refusée.');
        } catch (PartnerRuleViolation $e) {
            $this->assertSame('partners.role_required', $e->errorCode);
            $this->assertSame(422, $e->status);
        }
    }

    public function test_reference_prefix_and_format(): void
    {
        $this->assertSame('CLI', PartnerRules::referencePrefix(true, false));
        $this->assertSame('CLI', PartnerRules::referencePrefix(true, true));
        $this->assertSame('FRN', PartnerRules::referencePrefix(false, true));
        $this->assertSame('CLI-2027-0001', PartnerRules::formatReference('CLI', 2027, 1));
        $this->assertSame('FRN-2027-12345', PartnerRules::formatReference('FRN', 2027, 12345));
        $this->assertSame(['customer', 'supplier'], PartnerRules::roles(true, true));
        $this->assertSame([], PartnerRules::roles(false, false));
    }
}

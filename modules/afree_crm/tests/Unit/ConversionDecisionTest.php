<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Unit;

use Afree\Crm\Application\Conversion\ConversionDecision;
use Afree\Crm\Application\Conversion\ConversionMode;
use Afree\Crm\Application\Conversion\ConvertLead;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class ConversionDecisionTest extends TestCase
{
    public function test_request_id_is_stable_for_a_lead(): void
    {
        $id = '0193b3c4-0000-7000-8000-000000000001';

        $this->assertSame('crm:prospect:'.$id.':conversion', ConvertLead::requestId($id));
        $this->assertLessThanOrEqual(100, mb_strlen(ConvertLead::requestId($id)));
    }

    public function test_create_decision_trims_an_empty_tax_id(): void
    {
        $decision = ConversionDecision::create('individual', '   ');

        $this->assertSame(ConversionMode::Create, $decision->mode);
        $this->assertSame('individual', $decision->kind);
        $this->assertNull($decision->taxId);
    }

    public function test_existing_customer_must_be_named(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new ConversionDecision(ConversionMode::UseExisting, ' ');
    }

    public function test_unknown_customer_kind_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ConversionDecision::create('association');
    }
}

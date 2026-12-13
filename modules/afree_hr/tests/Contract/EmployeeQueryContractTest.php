<?php
declare(strict_types=1);
namespace Afree\Hr\Tests\Contract;
use Afree\Hr\Contracts\Dto\EmployeeSummary;
use Afree\Hr\Tests\Contract\Fakes\InMemoryEmployeeQuery;
use PHPUnit\Framework\TestCase;
final class EmployeeQueryContractTest extends TestCase
{
    public function test_employee_query_is_scoped_to_organization(): void
    {
        $query = new InMemoryEmployeeQuery();
        $query->add(new EmployeeSummary('emp-a','org-a','E-001','Employé A',null,null,'active'));
        $query->add(new EmployeeSummary('emp-b','org-b','E-001','Employé B',null,null,'active'));
        self::assertNull($query->find('org-a','emp-b'));
        self::assertSame(['emp-a'], array_map(static fn ($e): string => $e->id, $query->forOrganization('org-a')));
    }
}

<?php
declare(strict_types=1);
namespace Afree\Hr\Tests\Contract\Fakes;
use Afree\Hr\Contracts\Dto\EmployeeSummary;
use Afree\Hr\Contracts\Services\EmployeeQuery;
final class InMemoryEmployeeQuery implements EmployeeQuery
{
    /** @var list<EmployeeSummary> */ private array $employees = [];
    public function add(EmployeeSummary $employee): void { $this->employees[] = $employee; }
    public function find(string $organizationId, string $employeeId): ?EmployeeSummary
    {
        foreach ($this->employees as $employee) {
            if ($employee->organizationId === $organizationId && $employee->id === $employeeId) return $employee;
        }
        return null;
    }
    public function forOrganization(string $organizationId): array
    {
        return array_values(array_filter($this->employees, static fn (EmployeeSummary $e): bool => $e->organizationId === $organizationId));
    }
}

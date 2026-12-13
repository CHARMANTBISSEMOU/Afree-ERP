<?php
declare(strict_types=1);

namespace Afree\Hr\Contracts\Dto;

final readonly class EmployeeSummary
{
    public function __construct(
        public string $id,
        public string $organizationId,
        public string $employeeNumber,
        public string $displayName,
        public ?string $departmentId,
        public ?string $userId,
        public string $status,
    ) {}
}

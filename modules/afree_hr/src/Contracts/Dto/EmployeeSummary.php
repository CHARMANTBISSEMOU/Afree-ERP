<?php

declare(strict_types=1);
namespace Afree\Hr\Contracts\Dto;
final readonly class EmployeeSummary {
 public function __construct(public string $id,public string $organizationId,public string $employeeNumber,public string $firstName,public string $lastName,public string $status,public ?string $jobPositionId) {}
}

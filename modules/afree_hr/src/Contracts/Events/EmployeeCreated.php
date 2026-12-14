<?php

declare(strict_types=1);
namespace Afree\Hr\Contracts\Events;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
final class EmployeeCreated implements ShouldDispatchAfterCommit { public function __construct(public readonly string $employeeId,public readonly string $organizationId,public readonly int $actorUserId) {} }

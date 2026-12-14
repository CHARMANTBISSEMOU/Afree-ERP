<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Hr\Application\Exceptions\DepartmentNameAlreadyUsed;
use Afree\Hr\Application\Exceptions\TeamMemberAlreadyExists;
use Afree\Hr\Application\Exceptions\TeamMemberNotFound;
use Afree\Hr\Application\Exceptions\TeamNameAlreadyUsed;
use Afree\Hr\Application\Exceptions\TeamNotFound;
use Afree\Hr\Application\Exceptions\UserNotInOrganization;
use Afree\Hr\Contracts\Exceptions\DepartmentDeleted;
use Afree\Hr\Contracts\Exceptions\DepartmentNotFound;
use Afree\Hr\Domain\Exceptions\DepartmentRuleViolation;
use Afree\Hr\Domain\Exceptions\TeamRuleViolation;
use Afree\Hr\Http\Api\ApiProblemResponses;
use Afree\Hr\Http\Api\DomainErrorMapper;
use Afree\Hr\Http\Api\HrProblem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;
use Throwable;

/**
 * Concepts PHPUnit utilisés :
 * - #[DataProvider] : un même test est rejoué pour chaque ligne d'un tableau de cas.
 * - Un test du garde appelle directement handle() avec une requête et une fonction qui joue le rôle du contrôleur.
 */
final class ApiProblemResponsesTest extends TestCase
{
    /** @return array<string, array{0: Throwable, 1: int, 2: string}> */
    public static function mappedErrors(): array
    {
        return [
            'département introuvable' => [new DepartmentNotFound('d1'), 404, 'hr.department_not_found'],
            'département supprimé' => [new DepartmentDeleted('d1'), 409, 'hr.department_deleted'],
            'équipe introuvable' => [new TeamNotFound('t1'), 404, 'hr.team_not_found'],
            'membre introuvable' => [new TeamMemberNotFound('t1', 7), 404, 'hr.team_member_not_found'],
            'nom de département pris' => [new DepartmentNameAlreadyUsed('Ventes'), 409, 'hr.department_name_taken'],
            'nom d\'équipe pris' => [new TeamNameAlreadyUsed('Support'), 409, 'hr.team_name_taken'],
            'membre déjà présent' => [new TeamMemberAlreadyExists('t1', 7), 409, 'hr.team_member_exists'],
            'utilisateur hors organisation' => [new UserNotInOrganization(7), 422, 'hr.user_not_in_organization'],
            'nom de département requis' => [DepartmentRuleViolation::nameRequired(), 422, 'hr.department_name_required'],
            'nom de département trop long' => [DepartmentRuleViolation::nameTooLong(150), 422, 'hr.department_name_too_long'],
            'département déjà supprimé' => [DepartmentRuleViolation::alreadyDeleted(), 409, 'hr.department_already_deleted'],
            'nom d\'équipe requis' => [TeamRuleViolation::nameRequired(), 422, 'hr.team_name_required'],
            'département de l\'équipe requis' => [TeamRuleViolation::departmentRequired(), 422, 'hr.team_department_required'],
        ];
    }

    #[DataProvider('mappedErrors')]
    public function test_domain_errors_are_mapped_to_a_status_and_a_code(Throwable $error, int $status, string $code): void
    {
        $this->assertSame([$status, $code], DomainErrorMapper::map($error));
    }

    public function test_other_errors_are_not_mapped(): void
    {
        $this->assertNull(DomainErrorMapper::map(new RuntimeException('autre')));
    }

    public function test_a_problem_has_the_standard_shape(): void
    {
        $response = HrProblem::response(409, ['name' => ['Déjà pris.']], 'hr.department_name_taken');
        $body = json_decode((string) $response->getContent(), true);

        $this->assertSame(409, $response->getStatusCode());
        $this->assertStringStartsWith('application/problem+json', (string) $response->headers->get('Content-Type'));
        $this->assertSame('about:blank', $body['type']);
        $this->assertSame('Conflit', $body['title']);
        $this->assertSame(409, $body['status']);
        $this->assertSame('hr.department_name_taken', $body['code']);
        $this->assertSame(['name' => ['Déjà pris.']], $body['errors']);
    }

    public function test_a_problem_without_errors_or_code_leaves_them_out(): void
    {
        $body = json_decode((string) HrProblem::response(404)->getContent(), true);

        $this->assertSame('Ressource introuvable', $body['title']);
        $this->assertArrayNotHasKey('errors', $body);
        $this->assertArrayNotHasKey('code', $body);
    }

    public function test_a_successful_response_passes_through_untouched(): void
    {
        $response = $this->through(static fn () => response()->json(['ok' => true]));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame(['ok' => true], json_decode((string) $response->getContent(), true));
    }

    public function test_a_plain_json_error_is_turned_into_a_problem(): void
    {
        $response = $this->through(static fn () => response()->json(['message' => 'Refusé'], 403));
        $body = json_decode((string) $response->getContent(), true);

        $this->assertSame(403, $response->getStatusCode());
        $this->assertSame('Accès refusé', $body['title']);
        $this->assertArrayNotHasKey('message', $body);
    }

    public function test_the_errors_of_a_laravel_validation_response_are_kept(): void
    {
        $response = $this->through(static fn () => response()->json(
            ['message' => 'Invalide', 'errors' => ['name' => ['Le nom est obligatoire.']]],
            422,
        ));
        $body = json_decode((string) $response->getContent(), true);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(['name' => ['Le nom est obligatoire.']], $body['errors']);
    }

    public function test_an_existing_problem_is_left_untouched(): void
    {
        $problem = HrProblem::response(409, [], 'hr.team_name_taken');

        $response = $this->through(static fn () => $problem);

        $this->assertSame($problem, $response);
    }

    public function test_a_redirection_of_a_visitor_who_is_not_signed_in_becomes_a_401(): void
    {
        $response = $this->through(static fn () => new RedirectResponse('/login'));

        $this->assertSame(401, $response->getStatusCode());
        $this->assertSame('Authentification requise', json_decode((string) $response->getContent(), true)['title']);
    }

    public function test_a_thrown_http_exception_keeps_its_status(): void
    {
        $response = $this->through(static function (): never {
            throw new NotFoundHttpException();
        });

        $this->assertSame(404, $response->getStatusCode());
    }

    public function test_a_thrown_validation_exception_becomes_a_422_with_its_errors(): void
    {
        $response = $this->through(static function (): never {
            throw ValidationException::withMessages(['name' => ['Le nom est obligatoire.']]);
        });
        $body = json_decode((string) $response->getContent(), true);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertSame(['name' => ['Le nom est obligatoire.']], $body['errors']);
    }

    public function test_a_thrown_domain_error_keeps_its_module_code(): void
    {
        $response = $this->through(static function (): never {
            throw new DepartmentNotFound('d1');
        });
        $body = json_decode((string) $response->getContent(), true);

        $this->assertSame(404, $response->getStatusCode());
        $this->assertSame('hr.department_not_found', $body['code']);
    }

    public function test_an_unexpected_error_becomes_a_500_without_leaking_its_message(): void
    {
        $response = $this->through(static function (): never {
            throw new RuntimeException('secret interne');
        });

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringNotContainsString('secret interne', (string) $response->getContent());
    }

    /** Fait passer une fausse requête par le garde, avec $controller dans le rôle du contrôleur. */
    private function through(callable $controller): Response
    {
        $request = Request::create('/api/v1/hr/departments', 'GET');

        return (new ApiProblemResponses())->handle($request, $controller);
    }
}
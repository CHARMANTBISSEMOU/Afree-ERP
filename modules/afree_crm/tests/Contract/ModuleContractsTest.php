<?php

declare(strict_types=1);

namespace Afree\Crm\Tests\Contract;

use Afree\Crm\Contracts\Events\CrmEvent;
use Afree\Crm\Contracts\Events\LeadConverted;
use Afree\Crm\Contracts\Events\LeadCreated;
use Afree\Crm\Contracts\Events\OpportunityLost;
use Afree\Crm\Contracts\Events\OpportunityWon;
use Afree\Crm\Security\CrmGate;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Facades\Route;
use ReflectionClass;
use Tests\TestCase;

/**
 * Ce que le manifeste et la documentation promettent existe bien dans le code :
 * services liés, événements publiés, permissions vérifiées, routes /api/v1/crm documentées.
 */
final class ModuleContractsTest extends TestCase
{
    private const EVENTS = [
        'crm.lead.created' => LeadCreated::class,
        'crm.lead.converted' => LeadConverted::class,
        'crm.opportunity.won' => OpportunityWon::class,
        'crm.opportunity.lost' => OpportunityLost::class,
    ];

    /** @return array<string, mixed> */
    private function manifest(): array
    {
        return json_decode((string) file_get_contents(dirname(__DIR__, 2).'/module.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    public function test_every_declared_service_is_an_interface_bound_to_an_implementation(): void
    {
        $services = $this->manifest()['services'];
        $this->assertNotEmpty($services);

        foreach ($services as $contract) {
            $this->assertTrue(interface_exists($contract), $contract.' doit être une interface');
            $this->assertStringStartsWith('Afree\\Crm\\Contracts\\Services\\', $contract);
            $this->assertInstanceOf($contract, $this->app->make($contract));
        }
    }

    public function test_declared_events_match_the_published_event_classes(): void
    {
        $this->assertSame(array_keys(self::EVENTS), $this->manifest()['events']);

        foreach (self::EVENTS as $name => $class) {
            $this->assertSame($name, $class::NAME);
            $this->assertTrue(is_subclass_of($class, ShouldDispatchAfterCommit::class), $class.' doit attendre le commit');
            $this->assertStringStartsWith('Afree\\Crm\\Contracts\\Events\\', $class);
        }
    }

    public function test_event_payloads_never_carry_contact_data(): void
    {
        $events = [
            new LeadCreated('org', 'lead', 'new', 3, 7, 'corr'),
            new LeadConverted('org', 'lead', 'customer', false, 7, 'corr'),
            new OpportunityWon('org', 'opp', 'lead', 'customer', 7, 'corr'),
            new OpportunityLost('org', 'opp', 'lead', null, 7, 'corr'),
        ];

        foreach ($events as $event) {
            $payload = $event->toArray();
            foreach (['eventId', 'event', 'version', 'occurredAt', 'organizationId', 'correlationId', 'actorUserId'] as $key) {
                $this->assertArrayHasKey($key, $payload, $event::class);
            }
            $this->assertSame(1, $payload['version']);
            foreach (['email', 'phone', 'whatsappPhone', 'contactName', 'need', 'name'] as $forbidden) {
                $this->assertArrayNotHasKey($forbidden, $payload, $event::class);
            }
        }
        $this->assertFalse((new ReflectionClass(CrmEvent::class))->isInstantiable());
    }

    public function test_manifest_permissions_are_the_ones_checked_by_the_gate(): void
    {
        $this->assertSame(CrmGate::CODES, $this->manifest()['permissions']);
    }

    public function test_every_api_route_is_documented_in_openapi_and_the_reverse(): void
    {
        $openapi = (string) file_get_contents(dirname(__DIR__, 2).'/docs/openapi.yaml');
        preg_match_all('/^  (\/[^:]*):\s*$\n((?:    .*\n|\s*\n)+)/m', $openapi, $blocks, PREG_SET_ORDER);
        $documented = [];
        foreach ($blocks as [, $path, $body]) {
            preg_match_all('/^    (get|post|put|patch|delete):/m', $body, $methods);
            foreach ($methods[1] as $method) {
                $documented[] = strtoupper($method).' '.$path;
            }
        }

        $registered = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with($route->uri(), 'api/v1/crm/')) {
                continue;
            }
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $registered[] = $method.' '.substr($route->uri(), strlen('api/v1/crm'));
            }
        }

        sort($documented);
        sort($registered);
        $this->assertNotEmpty($registered);
        $this->assertSame($registered, $documented);
    }
}

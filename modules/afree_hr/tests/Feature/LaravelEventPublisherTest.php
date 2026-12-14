<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Feature;

use Afree\Hr\Contracts\Events\DepartmentCreated;
use Afree\Hr\Infrastructure\Events\LaravelEventPublisher;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Concepts PHPUnit utilisés :
 * - Event::fake() : remplace le système d'événements par une version qui note ce qui est envoyé,
 *   pour vérifier qu'un événement part sans rien exécuter d'autre.
 */
final class LaravelEventPublisherTest extends TestCase
{
    public function test_the_event_is_dispatched_through_laravel(): void
    {
        Event::fake([DepartmentCreated::class]);
        $event = new DepartmentCreated('o1', 'c1', 'd1', 'Ventes');

        $this->app->make(LaravelEventPublisher::class)->publish($event);

        Event::assertDispatched(
            DepartmentCreated::class,
            static fn (DepartmentCreated $dispatched): bool => $dispatched === $event,
        );
    }

    public function test_nothing_is_dispatched_before_publish_is_called(): void
    {
        Event::fake([DepartmentCreated::class]);

        $this->app->make(LaravelEventPublisher::class);

        Event::assertNotDispatched(DepartmentCreated::class);
    }
}
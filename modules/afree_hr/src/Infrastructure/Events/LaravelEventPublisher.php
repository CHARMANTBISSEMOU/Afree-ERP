<?php

declare(strict_types=1);

namespace Afree\Hr\Infrastructure\Events;

use Afree\Hr\Application\EventPublisher;
use Illuminate\Contracts\Events\Dispatcher;

/**
 * Concepts POO / PHP utilisés :
 * - Implémentation d'interface : le conteneur de Laravel fournira cette classe quand on demandera EventPublisher.
 * - Injection de dépendances : le constructeur reçoit le système d'événements de Laravel (Dispatcher).
 *
 * Publie les événements du module via le système d'événements de Laravel. Les événements marqués
 * ShouldDispatchAfterCommit (comme DepartmentCreated) n'partent qu'après le commit de la transaction
 * en cours, et jamais si elle est annulée.
 */
final class LaravelEventPublisher implements EventPublisher
{
    public function __construct(private readonly Dispatcher $events) {}

    public function publish(object $event): void
    {
        $this->events->dispatch($event);
    }
}
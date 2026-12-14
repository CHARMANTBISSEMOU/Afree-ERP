<?php

declare(strict_types=1);

namespace Afree\Hr\Tests\Support;

use Afree\Hr\Application\EventPublisher;

/**
 * Faux émetteur d'événements, réservé aux tests : il garde simplement dans une liste
 * les événements qu'on lui demande de publier, pour que les tests puissent les vérifier.
 */
final class RecordingEventPublisher implements EventPublisher
{
    /** @var list<object> */
    public array $published = [];

    public function publish(object $event): void
    {
        $this->published[] = $event;
    }
}
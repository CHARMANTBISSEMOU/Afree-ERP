<?php

declare(strict_types=1);

namespace Afree\Hr\Application;

/**
 * Concepts POO / PHP utilisés :
 * - Interface : un contrat sans code. Le service demande « publie cet événement » sans savoir comment.
 *   Plus tard, une version s'appuiera sur le système d'événements de Laravel, qui attend le commit.
 *   Les tests utilisent une version qui garde simplement les événements en mémoire.
 */
interface EventPublisher
{
    public function publish(object $event): void;
}
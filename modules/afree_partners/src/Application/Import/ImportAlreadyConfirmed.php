<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use RuntimeException;

/**
 * Tâche D3 : l'aperçu a déjà été importé (par une confirmation précédente ou simultanée). Répondu 409 par l'API.
 *
 * Concepts POO / PHP utilisés :
 * - Exception métier dédiée : le contrôleur l'attrape par son type et la traduit en code HTTP.
 */
final class ImportAlreadyConfirmed extends RuntimeException {}

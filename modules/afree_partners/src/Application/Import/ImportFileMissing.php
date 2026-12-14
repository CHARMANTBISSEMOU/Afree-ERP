<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use RuntimeException;

/**
 * Le fichier de l'import n'existe plus (purgé après 24 h) : il faut le téléverser de nouveau.
 *
 * Concepts POO / PHP utilisés :
 * - Exception métier minimale : héritage de RuntimeException, un type dédié pour que le contrôleur réponde 410.
 */
final class ImportFileMissing extends RuntimeException {}

<?php

declare(strict_types=1);

namespace Afree\Partners\Console;

use Afree\Partners\Application\Import\ImportFileStore;
use Illuminate\Console\Command;

/**
 * Tâche D3 : supprime les fichiers d'import (CSV téléversé et fichier d'erreurs) vieux de plus de 24 h.
 * Le journal partners_imports reste (il ne contient aucune donnée personnelle).
 * À planifier toutes les heures dans le manifeste du module (champ schedules).
 *
 * Concepts POO / PHP utilisés :
 * - Héritage : la commande hérite de Illuminate\Console\Command ; Laravel lit $signature pour le nom et les options.
 * - Injection par la méthode handle() : le conteneur fournit ImportFileStore à l'exécution.
 * - Constantes self::SUCCESS / self::FAILURE : codes de sortie standard d'une commande.
 */
final class PurgePartnerImports extends Command
{
    protected $signature = 'partners:purge-imports {--hours=24 : Âge minimal des fichiers à supprimer, en heures}';

    protected $description = 'Supprimer les fichiers d\'import CSV des partenaires vieux de plus de 24 h.';

    public function handle(ImportFileStore $files): int
    {
        $hours = (int) $this->option('hours');
        if ($hours < 1) {
            $this->error('--hours doit être au moins 1.');

            return self::FAILURE;
        }
        $this->info($files->purgeOlderThan($hours).' fichier(s) supprimé(s).');

        return self::SUCCESS;
    }
}

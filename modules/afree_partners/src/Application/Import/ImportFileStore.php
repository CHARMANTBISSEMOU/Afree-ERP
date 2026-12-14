<?php

declare(strict_types=1);

namespace Afree\Partners\Application\Import;

use Afree\Partners\Domain\Import\PartnerImport;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tâche D3 : fichiers PRIVÉS de l'import (le CSV téléversé et le fichier d'erreurs), sur le disque « local » (storage/app/private, jamais servi par le web).
 * Chemin : partner-imports/{organisation}/{import}.csv et {import}-errors.csv. La commande partners:purge-imports les supprime après 24 h.
 *
 * Concepts POO / PHP utilisés :
 * - Façade Storage : accès au système de fichiers de Laravel ; en test, Storage::fake() le remplace par un dossier temporaire.
 * - Constante de classe (DIRECTORY) : le dossier racine des imports, écrit une seule fois.
 * - Chemin dérivé de l'identifiant : aucune colonne en plus dans la table partners_imports.
 * - Valeur de retour nullable (?string) : absolutePath() renvoie null quand le fichier n'existe plus.
 */
final class ImportFileStore
{
    private const DIRECTORY = 'partner-imports';

    public function path(PartnerImport $import): string
    {
        return self::DIRECTORY.'/'.$import->organization_id.'/'.$import->id.'.csv';
    }

    public function errorsPath(PartnerImport $import): string
    {
        return self::DIRECTORY.'/'.$import->organization_id.'/'.$import->id.'-errors.csv';
    }

    /** Copie le fichier téléversé dans le stockage privé. */
    public function put(PartnerImport $import, string $sourcePath): void
    {
        $contents = @file_get_contents($sourcePath);
        if ($contents === false) {
            throw new RuntimeException('Fichier d\'import illisible.');
        }
        $this->disk()->put($this->path($import), $contents);
    }

    /** Chemin sur le disque du fichier de l'import, ou null s'il a été purgé. */
    public function absolutePath(PartnerImport $import): ?string
    {
        if (! $this->disk()->exists($this->path($import))) {
            return null;
        }

        return $this->disk()->path($this->path($import));
    }

    public function putErrors(PartnerImport $import, string $csv): void
    {
        $this->disk()->put($this->errorsPath($import), $csv);
    }

    public function deleteErrors(PartnerImport $import): void
    {
        $this->disk()->delete($this->errorsPath($import));
    }

    public function hasErrors(PartnerImport $import): bool
    {
        return $this->disk()->exists($this->errorsPath($import));
    }

    public function downloadErrors(PartnerImport $import): StreamedResponse
    {
        return $this->disk()->download(
            $this->errorsPath($import),
            'erreurs-import-'.$import->id.'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8'],
        );
    }

    /** Supprime les fichiers d'import vieux de plus de $hours heures ; renvoie leur nombre. */
    public function purgeOlderThan(int $hours): int
    {
        $limit = time() - $hours * 3600;
        $deleted = 0;
        foreach ($this->disk()->allFiles(self::DIRECTORY) as $file) {
            if ($this->disk()->lastModified($file) < $limit) {
                $this->disk()->delete($file);
                $deleted++;
            }
        }

        return $deleted;
    }

    /** @return Filesystem&FilesystemAdapter */
    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}

<?php
declare(strict_types=1);
namespace Afree\Base\Modules;
use DomainException;
use Illuminate\Console\Command;
final class ListModules extends Command
{
    protected $signature = 'afree:modules:list';
    protected $description = 'Inventorier les modules locaux et vérifier leurs dépendances déclarées.';
    public function handle(ManifestRegistry $registry): int
    {
        try {
            $modules=$registry->discover(base_path('modules'));
            $order=$registry->installationOrder($modules);
        } catch (DomainException $e) { $this->error($e->getMessage()); return self::FAILURE; }
        if ($order===[]) { $this->info('Aucun module métier découvert.'); return self::SUCCESS; }
        $this->table(['Module','Version','État'],array_map(fn($id)=>[$id,$modules[$id]['version'],'Détecté'],$order));
        return self::SUCCESS;
    }
}

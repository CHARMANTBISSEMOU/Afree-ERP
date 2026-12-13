<?php
declare(strict_types=1);
namespace Afree\Base\Modules;
use DomainException;
use JsonException;
final class ManifestRegistry
{
    public function discover(string $root): array
    {
        $manifests=[]; $prefixes=[];
        foreach (glob($root.'/*/module.json') ?: [] as $file) {
            $source = file_get_contents($file);
            if ($source === false) { throw new DomainException('Manifeste illisible : '.$file); }
            try { $m=json_decode($source,true,32,JSON_THROW_ON_ERROR); }
            catch (JsonException $e) { throw new DomainException('JSON de module invalide : '.$file,0,$e); }
            $id=$m['id']??null; $prefix=$m['table_prefix']??null; $version=$m['version']??null;
            if (!is_array($m) || !is_string($id) || !preg_match('/^afree_[a-z][a-z0-9_]*$/D',$id)
                || $id==='afree_base' || basename(dirname($file))!==$id
                || !is_string($prefix) || !preg_match('/^[a-z][a-z0-9_]*_$/D',$prefix) || $prefix==='base_'
                || !is_string($version) || !preg_match('/^\d+\.\d+\.\d+$/D',$version)) {
                throw new DomainException('Identifiant, préfixe ou version invalide : '.$file);
            }
            if(isset($manifests[$id]) || isset($prefixes[$prefix])) { throw new DomainException('Identifiant ou préfixe de module en double : '.$id); }
            foreach (['required','optional'] as $kind) {
                $deps=$m['dependencies'][$kind]??[];
                if (!is_array($deps)) { throw new DomainException('Dépendances invalides : '.$id); }
                foreach ($deps as $dep=>$range) {
                    if (!is_string($dep) || !preg_match('/^afree_[a-z][a-z0-9_]*$/D',$dep) || !is_string($range) || trim($range)==='' || $dep===$id) {
                        throw new DomainException('Dépendance invalide : '.$id);
                    }
                }
            }
            (new ManifestValidator())->assertValid($m);
            $prefixes[$prefix]=true;
            $manifests[$id]=$m;
        }
        ksort($manifests);
        return $manifests;
    }
    public function installationOrder(array $manifests): array
    {
        $visited=[]; $order=[];
        $visit=function(string $id) use (&$visit,&$visited,&$order,$manifests):void {
            if (($visited[$id]??0)===1) { throw new DomainException('Cycle de dépendances : '.$id); }
            if (($visited[$id]??0)===2 || $id==='afree_base') { return; }
            if (!isset($manifests[$id])) { throw new DomainException('Dépendance obligatoire absente : '.$id); }
            $visited[$id]=1;
            foreach ($manifests[$id]['dependencies']['required']??[] as $dep=>$_) { $visit($dep); }
            $visited[$id]=2; $order[]=$id;
        };
        foreach (array_keys($manifests) as $id) { $visit($id); }
        return $order;
    }
}

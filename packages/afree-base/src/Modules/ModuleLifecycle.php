<?php
declare(strict_types=1);
namespace Afree\Base\Modules;
use Afree\Base\Tenancy\OrganizationContext;
use DomainException;
use Illuminate\Support\Facades\DB;
final class ModuleLifecycle
{
    private ?array $catalog = null;
    public function __construct(private ManifestRegistry $registry, private OrganizationContext $access) {}
    public function catalog(): array
    {
        if ($this->catalog !== null) { return $this->catalog; }
        $catalog=$this->registry->discover(dirname(__DIR__,2).'/demo-catalog');
        foreach ($catalog as $module) {
            $p=$module['preview']??[];
            if (!is_string($module['name']??null) || !is_string($p['example']??null) || !is_array($p['tabs']??null) || !$p['tabs']) {
                throw new DomainException('Paquet d’aperçu incomplet.');
            }
            foreach ($p['tabs'] as $slug=>$label) {
                if (!is_string($slug) || !preg_match('/^[a-z0-9-]+$/D',$slug) || !is_string($label)) {
                    throw new DomainException('Onglet invalide.');
                }
            }
            foreach ($module['dependencies']['required']??[] as $dep=>$range) {
                $version=$dep==='afree_base' ? '1.0.0' : ($catalog[$dep]['version']??null);
                if (!$version || !$this->satisfies($version,$range)) {
                    throw new DomainException('Version incompatible pour '.$dep.'.');
                }
            }
        }
        $this->registry->installationOrder($catalog);
        return $this->catalog=$catalog;
    }
    private function satisfies(string $version,string $range): bool
    {
        if (preg_match('/^\^([1-9]\d*)\.(\d+)(?:\.(\d+))?$/D',$range,$m)) {
            return version_compare($version,$m[1].'.'.$m[2].'.'.($m[3]??'0'),'>=')
                && version_compare($version,((int)$m[1]+1).'.0.0','<');
        }
        return preg_match('/^\d+\.\d+\.\d+$/D',$range) && version_compare($version,$range,'==');
    }
    private function states(string $org): \Illuminate\Database\Query\Builder
    {
        return DB::table('base_module_installations')->where('organization_id',$org);
    }
    public function hasDownloadedExtensions(string $org): bool
    {
        return $this->states($org)->where('module_id', '!=', 'afree_org')
            ->whereIn('state', ['downloaded', 'installed', 'active'])->exists();
    }

    public function entries(string $org): array
    {
        $states=$this->states($org)->pluck('state','module_id');
        $entries=$this->catalog();
        foreach ($entries as $id=>&$m) { $m['state']=$id==='afree_org' ? 'active' : ($states[$id]??'available'); }
        return $entries;
    }
    public function permitted(int $user, string $org, string $code): bool
    {
        return $this->access->permits($user,$org,$code);
    }
    public function visible(int $user, string $org): array
    {
        $filtered=[];
        foreach ($this->entries($org) as $id=>$m) {
            if ($m['state']==='active' && $this->permitted($user,$org,self::permission($id))) { $filtered[$id]=$m; }
        }
        return $filtered;
    }

    /** @return list<string> */
    public function activeModuleIds(string $org): array
    {
        $active = $this->states($org)->where('state', 'active')->pluck('module_id')->all();
        foreach (['afree_stock' => 'afree_inventory', 'afree_purchases' => 'afree_purchase'] as $extension => $module) {
            if (in_array($extension, $active, true)) {
                $active[] = $module;
            }
        }
        $active[] = 'afree_org';

        return array_values(array_unique(array_map('strval', $active)));
    }
    public static function permission(string $id): string { return $id==='afree_org' ? 'afree.home.read' : 'afree.modules.'.$id.'.read'; }

    public function enablePreviews(string $org): void
    {
        DB::transaction(function () use ($org): void {
            $this->lock($org);
            foreach ($this->registry->installationOrder($this->catalog()) as $id) {
                if ($id==='afree_org') { continue; }
                foreach (['download','install','activate'] as $action) { $this->transition($org,$id,$action); }
            }
        },3);
    }
    public function apply(string $org,string $id,string $action): void
    {
        DB::transaction(function () use ($org,$id,$action): void {
            $this->lock($org);
            $this->transition($org,$id,$action);
        },3);
    }
    private function lock(string $org): void
    {
        if (!DB::table('base_organizations')->where('id',$org)->where('active',true)->lockForUpdate()->first()) {
            throw new DomainException('Entreprise indisponible.');
        }
    }
    private function save(string $org,string $id,string $state,?string $json): void
    {
        $time=now();
        DB::table('base_module_installations')->upsert(
            [['organization_id'=>$org,'module_id'=>$id,'state'=>$state,'manifest'=>$json,'created_at'=>$time,'updated_at'=>$time]],
            ['organization_id','module_id'],['state','manifest','updated_at']
        );
    }
    private function transition(string $org,string $id,string $action): void
    {
        if ($id==='afree_org') { throw new DomainException('Organisation est permanente.'); }
        $module=$this->catalog()[$id]??throw new DomainException('Module inconnu.');
        $states=$this->states($org)->get()->keyBy('module_id');
        $row=$states[$id]??null;
        $state=$row->state??'available';
        $required=$module['dependencies']['required']??[];
        $canonical=json_encode($module, JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        switch ($action) {
            case 'download':
                if (in_array($state,['available','removed','downloaded'],true)) { $this->save($org,$id,'downloaded',$canonical); }
                return;
            case 'install':
                if (in_array($state,['installed','active'],true)) { return; }
                if ($state!=='downloaded' || $row->manifest!==$canonical) { throw new DomainException('Téléchargez d’abord le paquet actuel.'); }
                foreach ($required as $dep=>$range) {
                    if (!in_array($dep,['afree_base','afree_org'],true) && !in_array($states[$dep]->state??'',['installed','active'],true)) {
                        throw new DomainException('Installez d’abord : '.$this->catalog()[$dep]['name'].'.');
                    }
                }
                DB::table('base_module_previews')->insertOrIgnore(['organization_id'=>$org,'module_id'=>$id,'example'=>$module['preview']['example'],'created_at'=>now(),'updated_at'=>now()]);
                $permission=self::permission($id);
                DB::table('base_permissions')->insertOrIgnore(['code'=>$permission]);
                $pid=DB::table('base_permissions')->where('code',$permission)->value('id');
                if ($role=DB::table('base_roles')->where('code','admin')->value('id')) {
                    DB::table('base_role_permissions')->insertOrIgnore(['role_id'=>$role,'permission_id'=>$pid]);
                }
                $this->save($org,$id,'installed',$canonical);
                return;
            case 'activate':
                if ($state==='active') { return; }
                if ($state!=='installed') { throw new DomainException('Installez d’abord ce module.'); }
                foreach ($required as $dep=>$range) {
                    if (!in_array($dep,['afree_base','afree_org'],true) && ($states[$dep]->state??'')!=='active') {
                        throw new DomainException('Activez d’abord : '.$this->catalog()[$dep]['name'].'.');
                    }
                }
                $this->save($org,$id,'active',$row->manifest);
                return;
            case 'deactivate':
            case 'remove':
                if ($state==='available' || $state==='removed' || ($action==='deactivate' && $state!=='active')) { return; }
                foreach ($this->catalog() as $otherId=>$other) {
                    $otherState=$states[$otherId]->state??'';
                    $blocks=$action==='remove' ? in_array($otherState,['installed','active'],true) : $otherState==='active';
                    if ($blocks && isset($other['dependencies']['required'][$id])) {
                        throw new DomainException(($action==='remove'?'Retirez':'Désactivez').' d’abord : '.$other['name'].'.');
                    }
                }
                $this->save($org,$id,$action==='remove'?'removed':'installed',$action==='remove'?null:$row->manifest);
                return;
        }
        throw new DomainException('Opération inconnue.');
    }
    public function example(string $org,string $id): ?string
    {
        return DB::table('base_module_previews')->where(['organization_id'=>$org,'module_id'=>$id])->value('example');
    }
}

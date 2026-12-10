<?php
declare(strict_types=1);
namespace Afree\Base\Modules;
use DomainException;
use Illuminate\Support\Facades\DB;
final class ExtensionFlow
{
    private const DETAILS = [
        'afree_org'=>['OR','Le point de départ de votre espace de travail.',[]],
        'afree_partners'=>['PA','Réunissez les clients et fournisseurs dans un même carnet d’adresses.',['nouveau-client'=>'Ajouter un client','nouveau-fournisseur'=>'Ajouter un fournisseur']],
        'afree_catalog'=>['CA','Classez les produits et services utilisés dans vos opérations.',['nouveau-produit'=>'Ajouter un produit']],
        'afree_stock'=>['ST','Consultez les quantités disponibles et suivez chaque mouvement.',['nouvelle-entree'=>'Enregistrer une entrée']],
        'afree_sales'=>['VE','Préparez des devis et suivez les commandes jusqu’à leur livraison.',['nouveau-devis'=>'Créer un devis']],
        'afree_purchases'=>['AC','Commandez auprès des fournisseurs et enregistrez les réceptions.',['nouvelle-commande'=>'Créer une commande fournisseur']],
        'afree_crm'=>['CR','Suivez vos prospects, opportunités et relances.',['nouveau-prospect'=>'Ajouter un prospect']],
        'afree_billing'=>['FA','Retrouvez les factures, enregistrez les paiements et suivez les avoirs.',['creer-facture'=>'Créer une facture']],
        'afree_hr'=>['RH','Retrouvez le personnel, les équipes et les absences.',['nouveau-conge'=>'Saisir une demande de congé']],
        'afree_reports'=>['PI','Suivez les indicateurs, les rapports et les alertes.',['nouveau-rapport'=>'Préparer un rapport']],
    ];
    public function __construct(private ModuleLifecycle $lifecycle,private ManifestRegistry $registry) {}
    public function presentation(string $id): array
    {
        [$icon,$description,$tasks]=self::DETAILS[$id]??['EX','Extension Afree-ERP.',[]];
        return compact('icon','description','tasks');
    }
    public function ordered(array $entries): array
    {
        $result=[];
        foreach (self::DETAILS as $id=>$_) {
            if (isset($entries[$id])) { $result[$id]=$entries[$id]; }
        }
        return $result+$entries;
    }
    public function missing(string $id,array $entries): array
    {
        $wanted=array_keys($entries[$id]['dependencies']['required']??[]);
        return array_filter($this->ordered($entries), static fn($m,$key)=>in_array($key,$wanted,true) && $m['state']!=='active',ARRAY_FILTER_USE_BOTH);
    }
    public function installationPlan(string $id,array $entries): array
    {
        $needed=[];
        $visit=function (string $key) use (&$visit,&$needed,$entries):void {
            if ($key==='afree_base' || isset($needed[$key])) { return; }
            $entry=$entries[$key]??throw new DomainException('Un prérequis est indisponible.');
            if ($entry['state']==='active') { return; }
            $needed[$key]=$entry;
            foreach (array_keys($entry['dependencies']['required']??[]) as $dep) { $visit($dep); }
        };
        $visit($id);
        $plan=[];
        foreach ($this->registry->installationOrder($entries) as $key) {
            if (isset($needed[$key])) { $plan[$key]=$needed[$key]; }
        }
        return $plan;
    }

    public function install(string $org,string $id,?\Closure $progress=null,?string $stamp=null): void
    {
        $this->atomically($org,function () use ($org,$id,$progress,$stamp):void {
            if ($progress) { $progress('checking'); }
            $entries=$this->lifecycle->entries($org);
            $current=$entries[$id]??throw new DomainException('Extension inconnue.');
            if ($id==='afree_org') { throw new DomainException('Organisation est déjà incluse.'); }
            if ($current['state']==='active') { return; }
            $plan=$this->installationPlan($id,$entries);
            if ($stamp===null) {
                if (count($plan)>1) { throw new DomainException('Installez d’abord les extensions indiquées ci-dessous.'); }
            } elseif (!hash_equals($this->fingerprint($org,$plan),$stamp)) {
                throw new DomainException('La liste des prérequis a changé. Actualisez la fiche avant de réessayer.');
            }
            foreach ($plan as $key=>$item) {
                if ($progress) { $progress('downloading',['message'=>'Récupération : '.$item['name'].'…']); }
                $this->lifecycle->apply($org,$key,'download');
            }
            foreach ($plan as $key=>$item) {
                if ($progress) { $progress('installing',['message'=>'Installation et activation : '.$item['name'].'…']); }
                $this->lifecycle->apply($org,$key,'install');
                $this->lifecycle->apply($org,$key,'activate');
            }
        });
    }
    public function removalPlan(string $id,array $entries): array
    {
        if ($id==='afree_org') { return []; }
        $marked=[$id=>true];
        $order=array_reverse($this->registry->installationOrder($entries));
        do {
            $before=count($marked);
            foreach ($order as $key) {
                if ($key==='afree_org' || !in_array($entries[$key]['state'],['active','installed'],true)) { continue; }
                if (array_intersect_key($entries[$key]['dependencies']['required']??[],$marked)) { $marked[$key]=true; }
            }
        } while (count($marked)>$before);
        $result=[];
        foreach ($order as $key) { if (isset($marked[$key])) { $result[$key]=$entries[$key]; } }
        return $result;
    }
    public function fingerprint(string $org,array $plan): string
    {
        return hash('sha256',$org.'|'.implode('|',array_keys($plan)));
    }
    public function uninstall(string $org,string $id,string $fingerprint,bool $cascade): void
    {
        $this->atomically($org,function () use ($org,$id,$fingerprint,$cascade):void {
            if ($id==='afree_org') { throw new DomainException('Organisation ne se désinstalle pas.'); }
            $entries=$this->lifecycle->entries($org);
            if (!in_array($entries[$id]['state']??'',['active','installed'],true)) { throw new DomainException('Cette extension n’est pas installée.'); }
            $plan=$this->removalPlan($id,$entries);
            if (!hash_equals($this->fingerprint($org,$plan),$fingerprint)) {
                throw new DomainException('La liste des extensions a changé. Vérifiez-la avant de confirmer.');
            }
            if (count($plan)>1 && !$cascade) { throw new DomainException('Désinstallez d’abord les extensions listées ou confirmez leur retrait groupé.'); }
            foreach ($plan as $key=>$_) { $this->lifecycle->apply($org,$key,'remove'); }
        });
    }
    private function atomically(string $org,\Closure $action): void
    {
        DB::transaction(function () use ($org,$action):void {
            if (!DB::table('base_organizations')->where('id',$org)->where('active',true)->lockForUpdate()->first()) {
                throw new DomainException('Entreprise indisponible.');
            }
            $action();
        },3);
    }
}

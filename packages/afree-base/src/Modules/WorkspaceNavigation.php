<?php
declare(strict_types=1);
namespace Afree\Base\Modules;

final class WorkspaceNavigation
{
    public const SECTIONS = [
        'relation-client' => 'Relation client',
        'ventes-finances' => 'Ventes et finances',
        'achats-stocks' => 'Achats et stocks',
        'equipe' => 'Équipe',
    ];

    private const GROUPS = [
        'Relation client'=>[
            ['afree_partners','clients','Clients','PA'],['afree_crm','prospects','Prospects','CR'],
        ],
        'Ventes et finances'=>[
            ['afree_billing','factures','Factures','FA'],['afree_sales','devis','Devis','VE'],['afree_billing','paiements','Paiements',''],
        ],
        'Achats et stocks'=>[
            ['afree_purchases','commandes-fournisseurs','Commandes fournisseurs','AC'],['afree_stock','disponibilites','Stock disponible','ST'],
            ['afree_catalog','produits','Produits et services','CA'],['afree_partners','fournisseurs','Fournisseurs',''],
        ],
        'Équipe'=>[['afree_hr','personnel','Employés','RH']],
    ];
    public function visibleGroups(array $allowed, ?callable $canUseTab = null): array
    {
        $result=[];
        foreach (self::GROUPS as $group=>$links) {
            foreach ($links as [$module,$tab,$label,$icon]) {
                if (isset($allowed[$module]['preview']['tabs'][$tab]) && ($canUseTab === null || $canUseTab($module, $tab))) {
                    $result[$group][]=compact('module','tab','label','icon');
                }
            }
        }
        return $result;
    }
    public function shortcuts(array $allowed): array
    {
        $result=[];
        foreach ([
            ['afree_billing','creer-facture','Créer une facture','Préparer une nouvelle facture.','FA'],
            ['afree_partners','nouveau-client','Ajouter un client','Ouvrir une nouvelle fiche client.','PA'],
            ['afree_sales','nouveau-devis','Créer un devis','Préparer une proposition commerciale.','VE'],
        ] as [$module,$tab,$label,$hint,$icon]) {
            if (isset($allowed[$module])) { $result[]=compact('module','tab','label','hint','icon'); }
        }
        return $result;
    }
}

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

    public const SECTION_PHOTOS = [
        'relation-client' => 'clients',
        'ventes-finances' => 'factures',
        'achats-stocks' => 'disponibilites',
        'equipe' => 'personnel',
    ];

    /** Menu sections for the first-party modules whose manifests predate sidebar sections. */
    public const MODULE_SECTIONS = [
        'afree_billing' => 'ventes-finances',
        'afree_inventory' => 'achats-stocks',
        'afree_purchase' => 'achats-stocks',
    ];

    public const MENU_SUBGROUPS = [
        'afree_billing' => ['Facturation', 'factures'],
        'afree_inventory' => ['Stocks', 'disponibilites'],
        'afree_purchase' => ['Achats', 'commandes-fournisseurs'],
    ];

    private const GROUPS = [
        'Relation client'=>[
            ['afree_partners','clients','Clients','PA'],['afree_crm','prospects','Prospects','CR'],
        ],
        'Ventes et finances'=>[
            ['afree_billing','factures','Factures','FA'],['afree_sales','devis','Devis','VE'],['afree_billing','paiements','Paiements','FA'],
        ],
        'Achats et stocks'=>[
            ['afree_purchases','commandes-fournisseurs','Commandes fournisseurs','AC'],['afree_stock','disponibilites','Stock disponible','ST'],
            ['afree_catalog','produits','Produits et services','CA'],['afree_partners','fournisseurs','Fournisseurs','PA'],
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
}

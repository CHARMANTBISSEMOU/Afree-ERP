<?php

declare(strict_types=1);

namespace Afree\Base\Modules;

use Afree\Base\Tenancy\OrganizationContext;
use Illuminate\Support\Facades\Route;

/** Raccourcis vers les écrans métier réels, dans l’ordre de travail. */
final class WorkflowNavigation
{
    private const WORKFLOWS = [
        'organisation' => ['Organisation', 'organisation', [
            ['afree_org', 'organisation.profil.voir', 'Fiche de l’entreprise', 'org.profil.lire'],
        ]],
        'approvisionnement' => ['Approvisionner et suivre le stock', 'commandes-fournisseurs', [
            ['afree_partners', 'partners.suppliers.index', 'Fournisseurs', 'partners.supplier.read'],
            ['afree_catalog', 'catalog.products.index', 'Produits', 'catalog.product.read'],
            ['afree_catalog', 'catalog.services.index', 'Services', 'catalog.product.read'],
            ['afree_purchases', 'purchase.orders.index', 'Commandes fournisseurs', 'purchase.order.read'],
            ['afree_purchases', 'purchase.receipts.index', 'Réceptions fournisseurs', 'purchase.receipt.create'],
            ['afree_stock', 'inventory.stock.index', 'Stock disponible', 'inventory.stock.read'],
            ['afree_stock', 'inventory.adjustments.index', 'Inventaires et écarts', ['inventory.stock.read', 'inventory.adjustment.create', 'inventory.adjustment.validate']],
        ]],
        'vente' => ['Du prospect à la livraison', 'devis', [
            ['afree_crm', 'crm.leads.index', 'Prospects', 'afree.modules.afree_crm.read'],
            ['afree_partners', 'partners.customers.index', 'Clients', 'partners.customer.read'],
            ['afree_sales', 'sales.quotes.index', 'Devis', 'sales.quote.read'],
            ['afree_sales', 'sales.orders.index', 'Commandes clients', 'sales.order.read'],
            ['afree_sales', 'sales.deliveries.index', 'Livraisons clients', 'sales.order.read'],
        ]],
        'encaissement' => ['Facturer et encaisser', 'factures', [
            ['afree_billing', 'billing.invoices.index', 'Factures', 'billing.invoice.read'],
            ['afree_billing', 'billing.payments.index', 'Paiements', 'billing.payment.read'],
            ['afree_billing', 'billing.receivables.index', 'Impayés', 'billing.payment.read'],
        ]],
        'equipe' => ['Gérer l’équipe', 'personnel', [
            ['afree_hr', 'hr.employees.index', 'Personnel', 'hr.employee.read'],
            ['afree_hr', 'hr.leaves.index', 'Congés', 'hr.leave.read'],
        ]],
        'pilotage' => ['Piloter l’activité', 'rapports', [
            ['afree_reports', 'reporting.dashboard', 'Tableau de bord', 'reporting.dashboard.read'],
            ['afree_reports', 'reporting.reports.index', 'Rapports', 'reporting.report.run'],
            ['afree_reports', 'reporting.alerts.index', 'Alertes', 'reporting.alert.read'],
        ]],
    ];

    public function __construct(private readonly OrganizationContext $access) {}

    /**
     * @param array<string, mixed> $visibleModules
     * @return array<string, array{title:string, image:string, links:list<array{label:string, url:string}>}>
     */
    public function forWorkspace(int $userId, string $org, array $visibleModules): array
    {
        $workflows = [];
        $permissions = $this->access->permissionSet($userId, $org);

        foreach (self::WORKFLOWS as $id => [$title, $image, $routes]) {
            $links = [];
            foreach ($routes as [$module, $route, $label, $permission]) {
                if (! isset($visibleModules[$module]) || ! Route::has($route)) {
                    continue;
                }
                if (! array_intersect_key($permissions, array_fill_keys((array) $permission, true))) {
                    continue;
                }
                $links[] = ['label' => $label, 'url' => route($route)];
            }
            if ($links !== []) {
                $workflows[$id] = compact('title', 'image', 'links');
            }
        }

        return $workflows;
    }
}

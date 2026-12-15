@php
    /** @var \Afree\Purchase\Presentation\PurchaseViewFormatter  */
    /** @var list<array<string, mixed>>  */
    /** @var string  */
@endphp
<section class="afree-purchase-orders">
    <header class="afree-purchase-header">
        <h1>Commandes fournisseurs</h1>
        <a href="{{ route('purchase.orders.create') ?? '#create-order' }}" class="btn btn-primary">
            Nouvelle commande
        </a>
    </header>

    <table class="table afree-purchase-table">
        <thead>
            <tr>
                <th>Référence</th>
                <th>Fournisseur</th>
                <th>Statut</th>
                <th>Total</th>
                <th>Actions</th>
            </tr>
        </thead>
        <tbody>
            @forelse ( as )
                <tr>
                    <td>{{ ['reference'] ?? ['id'] }}</td>
                    <td>
                        {{ ['supplier_name'] ?? ['supplier_id'] }}
                        @if (!empty(['supplier_archived']))
                            <span class="badge badge-warning">Archivé (lecture seule)</span>
                        @endif
                    </td>
                    <td>{{ ->statusLabel((string) (['status'] ?? 'draft')) }}</td>
                    <td>{{ ->formatMoney((string) (['grand_total'] ?? '0.00'), ) }}</td>
                    <td>
                        <a href="#order-{{ ['id'] }}">Détails / Réception</a>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5">Aucune commande enregistrée pour cette organisation.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</section>
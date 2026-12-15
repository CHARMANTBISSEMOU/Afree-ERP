@php
    /** @var \Afree\Purchase\Presentation\PurchaseViewFormatter  */
    /** @var list<array<string, mixed>>  */
    /** @var string  */
@endphp
<section class="afree-purchase-approval-rules">
    <header class="afree-purchase-header">
        <h1>Règles d'approbation des commandes</h1>
        <p class="notice">
            Séparation des tâches : le créateur d'une commande ne peut jamais approuver sa propre commande (purchase.order.approve).
        </p>
    </header>

    <table class="table afree-purchase-rules-table">
        <thead>
            <tr>
                <th>Règle</th>
                <th>Montant minimum</th>
                <th>Montant maximum</th>
                <th>Devise</th>
                <th>Approbations requises</th>
                <th>État</th>
            </tr>
        </thead>
        <tbody>
            @forelse ( as )
                @php
                     = (string) (['currency'] ?? ( ?? 'XAF'));
                @endphp
                <tr>
                    <td>{{ ['name'] ?? ['id'] }}</td>
                    <td>{{ ->formatMoney((string) (['min_amount'] ?? '0.00'), ) }}</td>
                    <td>
                        @if (!empty(['max_amount']))
                            {{ ->formatMoney((string) ['max_amount'], ) }}
                        @else
                            Illimité
                        @endif
                    </td>
                    <td>{{ strtoupper() }}</td>
                    <td>{{ (int) (['required_approvals'] ?? 1) }}</td>
                    <td>{{ !empty(['is_active']) ? 'Active' : 'Inactive' }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6">Aucune règle d'approbation configurée pour cette organisation.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <form method="POST" action="{{ route('purchase.approvals.rules.store') ?? '#store-approval-rule' }}" class="afree-purchase-rule-form">
        @csrf
        <h2>Ajouter une règle de seuil</h2>

        <div class="form-group">
            <label for="rule_name">Nom de la règle</label>
            <input id="rule_name" name="name" type="text" required>
        </div>

        <div class="form-group">
            <label for="min_amount">Montant minimum</label>
            <input id="min_amount" name="min_amount" type="text" value="0.00" required>
        </div>

        <div class="form-group">
            <label for="max_amount">Montant maximum (laisser vide si illimité)</label>
            <input id="max_amount" name="max_amount" type="text" placeholder="ex. 50000.00">
        </div>

        <div class="form-group">
            <label for="rule_currency">Devise</label>
            <input id="rule_currency" name="currency" type="text" maxlength="3" value="{{  ?? 'XAF' }}" required>
        </div>

        <div class="form-group">
            <label for="required_approvals">Nombre d'approbations requises</label>
            <input id="required_approvals" name="required_approvals" type="number" min="1" value="1" required>
        </div>

        <button type="submit" class="btn btn-primary">Enregistrer la règle</button>
    </form>
</section>
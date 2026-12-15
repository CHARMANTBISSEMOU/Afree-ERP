@php
    /** @var \Afree\Purchase\Presentation\PurchaseViewFormatter  */
    /** @var array<string, mixed>  */
    /** @var list<array<string, mixed>>  */
    /** @var list<array<string, mixed>>  */
    /** @var string  */
@endphp
<section class="afree-purchase-receipts">
    <h1>Réception de commande — {{ ['reference'] ?? ['id'] }}</h1>
    <p>
        Statut actuel :
        <strong>{{ ->statusLabel((string) (['status'] ?? 'open')) }}</strong>
    </p>

    <form method="POST" action="{{ route('purchase.orders.receipts.store', ['order' => ['id']]) ?? '#store-receipt' }}">
        @csrf

        <div class="form-group">
            <label for="batch_idempotency_key">Clé d'idempotence du lot de réception</label>
            <input
                id="batch_idempotency_key"
                name="batch_idempotency_key"
                type="text"
                value="{{  ?? '' }}"
                required
            >
        </div>

        <table class="table afree-purchase-receipt-table">
            <thead>
                <tr>
                    <th>Ligne / Article</th>
                    <th>Commandé</th>
                    <th>Déjà reçu</th>
                    <th>Reliquat restant</th>
                    <th>Entrepôt</th>
                    <th>Quantité reçue</th>
                    <th>Réf. réception</th>
                    <th>Clé ligne</th>
                </tr>
            </thead>
            <tbody>
                @foreach ( as  => )
                    @php
                         = ['unit'] ?? null;
                         = (string) (['remaining_quantity'] ?? '0.000000');
                    @endphp
                    <tr>
                        <td>
                            <input type="hidden" name="receipts[{{  }}][line_id]" value="{{ ['line_id'] ?? ['id'] }}">
                            {{ ['sku'] ?? ['product_id'] }} — {{ ['label'] ?? '' }}
                        </td>
                        <td>{{ ->formatQuantity((string) (['ordered_quantity'] ?? '0'), ) }}</td>
                        <td>{{ ->formatQuantity((string) (['received_quantity'] ?? '0'), ) }}</td>
                        <td><strong>{{ ->formatQuantity(, ) }}</strong></td>
                        <td>
                            <select name="receipts[{{  }}][warehouse_id]">
                                @foreach ( as )
                                    <option value="{{ ['id'] }}">{{ ['name'] }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <input
                                name="receipts[{{  }}][quantity]"
                                type="text"
                                value="0"
                                aria-label="Quantité reçue ligne {{  + 1 }}"
                            >
                        </td>
                        <td>
                            <input
                                name="receipts[{{  }}][receipt_reference]"
                                type="text"
                                value="REC-{{ strtoupper((string) (['id'] ?? 'PO')) }}-{{  + 1 }}"
                            >
                        </td>
                        <td>
                            <input
                                name="receipts[{{  }}][idempotency_key]"
                                type="text"
                                value="{{ ( ?? 'batch') . '-line-' . ( + 1) }}"
                            >
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <button type="submit" class="btn btn-primary">Valider la réception</button>
    </form>
</section>
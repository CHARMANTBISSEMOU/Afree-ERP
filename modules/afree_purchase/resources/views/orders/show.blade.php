<main class="container py-4"><nav><a href="{{ route('purchase.orders.index') }}">Commandes fournisseurs</a> / {{ $order->reference }}</nav><header class="my-4"><h1>{{ $order->reference }}</h1><p>Fournisseur : {{ $order->supplier_name_snapshot }} · Créée le {{ $order->created_at?->format('d/m/Y') }} · État : {{ __('purchase::purchase.status_'.$order->status->value) }}</p><p>Livraison souhaitée : {{ $order->expected_delivery_date?->format('d/m/Y') ?? 'Non précisée' }} · Conditions de paiement : {{ $order->payment_term_days !== null ? $order->payment_term_days.' jours' : 'Non précisées' }}</p><p>Total HT {{ $order->total_excl_tax }} · Taxes {{ $order->total_tax }} · Total TTC {{ $order->total_incl_tax }} {{ $order->currency }}</p></header>
    @include('purchase::orders.receipt-notice')
    @if ($errors->any())<div class="alert alert-danger" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
    <h2>Articles commandés</h2><div class="table-responsive"><table class="table"><thead><tr><th>Article</th><th>Commandé</th><th>Reçu</th><th>Reste à recevoir</th><th>Prix unitaire</th><th>Total HT</th></tr></thead><tbody>@foreach ($order->lines as $line)<tr><td>{{ $line->product_sku_snapshot }} — {{ $line->product_name_snapshot }}</td><td>{{ $line->ordered_qty }} {{ $line->unit_code }}</td><td>{{ $line->received_qty }}</td><td>{{ $line->remaining_qty }}</td><td>{{ $line->negotiated_unit_price }} {{ $order->currency }}</td><td>{{ $line->line_total_excl_tax }}</td></tr>@endforeach</tbody></table></div>
    <h2>Historique</h2><ol>@foreach ($order->statusHistory as $history)<li>{{ $history->created_at?->format('d/m/Y H:i') }} — {{ $history->from_status ?? 'création' }} → {{ $history->to_status }}@if($history->reason) ({{ $history->reason }})@endif</li>@endforeach</ol>
    @if ($canSubmit && $order->status->value === 'draft')<form method="post" action="{{ route('purchase.orders.submit', $order->id) }}" class="d-inline">@csrf<button class="btn btn-primary">Soumettre à validation</button></form>@endif
    @if ($canApprove && $order->status->value === 'pending_approval')<form method="post" action="{{ route('purchase.orders.approve', $order->id) }}" class="d-inline">@csrf<label>Commentaire <input name="reason" maxlength="255"></label><button class="btn btn-success">Approuver</button></form>@endif
    @if ($canCancel && !in_array($order->status->value, ['received','cancelled'], true))<form method="post" action="{{ route('purchase.orders.cancel', $order->id) }}" class="d-inline" onsubmit="return confirm('Annuler cette commande ?')">@csrf<label>Motif <input name="reason" maxlength="255"></label><button class="btn btn-outline-danger">Annuler la commande</button></form>@endif
    @if ($canReceive && in_array($order->status->value, ['open','partially_received'], true))<section class="mt-5"><h2>Enregistrer une réception</h2>@if ($warehouses === [])<p>Aucun entrepôt actif n’est disponible.</p>@else<form method="post" action="{{ route('purchase.orders.receipts.store', $order->id) }}">@csrf<input type="hidden" name="idempotency_key" value="{{ (string) \Illuminate\Support\Str::uuid() }}"><label class="d-block mb-3">Entrepôt<select required class="form-select" name="warehouse_id"><option value="">Choisir</option>@foreach($warehouses as $warehouse)<option value="{{ $warehouse->id }}" @selected($warehouse->isDefault)>{{ $warehouse->code }} — {{ $warehouse->name }}</option>@endforeach</select></label>@foreach($order->lines as $i=>$line)@if(bccomp((string)$line->remaining_qty, '0.000', 3) > 0)<fieldset class="border rounded p-3 mb-2"><legend>{{ $line->product_sku_snapshot }} — reste {{ $line->remaining_qty }} {{ $line->unit_code }}</legend><input type="hidden" name="lines[{{ $i }}][purchase_order_line_id]" value="{{ $line->id }}"><label>Quantité reçue<input class="form-control" type="number" step="0.001" min="0.001" max="{{ $line->remaining_qty }}" name="lines[{{ $i }}][quantity]"></label></fieldset>@endif @endforeach<button class="btn btn-primary">Valider la réception et mettre à jour le stock</button></form>@endif</section>@endif
    @if ($order->receipts->isNotEmpty())
        @php($orderLinesById = $order->lines->keyBy('id'))
        <section class="mt-5" aria-labelledby="registered-receipts">
            <h2 id="registered-receipts">Réceptions enregistrées</h2>
            @foreach ($order->receipts as $receipt)
                <article class="border rounded p-3 mb-3">
                    <h3>{{ $receipt->reference }}</h3>
                    <p>{{ $receipt->received_at?->format('d/m/Y H:i') }}</p>
                    <ul>
                        @foreach ($receipt->lines as $receiptLine)
                            @php($orderLine = $orderLinesById->get($receiptLine->purchase_order_line_id))
                            <li>
                                {{ $orderLine?->product_name_snapshot ?? 'Article' }} :
                                {{ $receiptLine->quantity }} {{ $orderLine?->unit_code }}
                                @if ($canViewStockMovements && $receiptLine->stock_movement_reference)
                                    <a href="{{ route('inventory.movements.index', ['movement_id' => $receiptLine->stock_movement_reference]) }}">Voir le mouvement de stock</a>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </article>
            @endforeach
        </section>
    @endif
</main>

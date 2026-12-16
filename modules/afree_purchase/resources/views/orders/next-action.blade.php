<section class="border rounded p-3 mb-4" aria-labelledby="purchase-next-action">
    <h2 id="purchase-next-action" class="h4">Suite de la commande</h2>
    @switch($order->status->value)
        @case('draft')
            <p>Vérifiez le fournisseur, les quantités et les prix, puis soumettez la commande. Une approbation pourra être requise selon les règles de votre entreprise.</p>
            @if ($canSubmit)
                <form method="post" action="{{ route('purchase.orders.submit', $order->id) }}">
                    @csrf
                    <button type="submit" class="btn btn-primary">Soumettre à validation</button>
                </form>
            @else
                <p>Une personne autorisée doit soumettre cette commande.</p>
            @endif
            @break

        @case('submitted')
            <p>La commande est soumise. Attendez qu’elle soit ouverte avant d’enregistrer une réception.</p>
            @break

        @case('pending_approval')
            <p>Approbations restantes : {{ $remainingApprovals }}. La réception sera disponible après la dernière approbation.</p>
            @if ($canApprove)
                <form method="post" action="{{ route('purchase.orders.approve', $order->id) }}">
                    @csrf
                    <label>Commentaire facultatif <input name="reason" maxlength="255"></label>
                    <button type="submit" class="btn btn-success">Approuver</button>
                </form>
            @elseif ($isAuthor)
                <p>L’auteur ne peut pas approuver sa propre commande. Une autre personne autorisée doit le faire.</p>
            @elseif ($alreadyApproved)
                <p>Votre approbation est enregistrée. Attendez les approbations des autres personnes autorisées.</p>
            @else
                <p>Une personne autorisée doit approuver la commande.</p>
            @endif
            @break

        @case('open')
        @case('partially_received')
            @if ($order->status->value === 'partially_received')
                <p>Une partie a déjà été reçue. Enregistrez uniquement ce qui vient d’arriver, sans dépasser le reste indiqué pour chaque article.</p>
            @else
                <p>La commande est ouverte. Quand les articles arrivent, enregistrez les quantités effectivement reçues pour mettre le stock à jour.</p>
            @endif
            @if (!$canReceive)
                <p>Une personne autorisée doit enregistrer la réception.</p>
            @elseif (!$stockAvailable)
                <p>Activez les modules Stocks et Catalogue pour pouvoir enregistrer la réception.</p>
            @elseif ($warehouses === [])
                <p>Aucun entrepôt actif n’est disponible. Configurez-en un dans Stocks avant de réceptionner.</p>
            @else
                <a class="btn btn-primary" href="#purchase-receive">{{ $order->status->value === 'partially_received' ? 'Enregistrer la prochaine réception' : 'Enregistrer une réception' }}</a>
            @endif
            @break

        @case('received')
            <p>Toutes les quantités ont été reçues. Aucune nouvelle réception n’est nécessaire.</p>
            @if ($canViewStockMovements && $order->receipts->contains(fn ($receipt) => $receipt->lines->contains(fn ($line) => $line->stock_movement_reference !== null)))
                <a href="#registered-receipts">Voir les réceptions et leurs mouvements de stock</a>
            @endif
            @break

        @case('cancelled')
            <p>La commande est annulée. Aucune nouvelle réception n’est possible.</p>
            @break
    @endswitch
</section>

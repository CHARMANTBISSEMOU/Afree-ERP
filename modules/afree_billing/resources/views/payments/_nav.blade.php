<nav class="bl-tabs" aria-label="Navigation Facturation">
    <a href="{{ route('billing.payments.index') }}" @if(request()->routeIs('billing.payments.index') || request()->routeIs('billing.payments.show')) aria-current="page" @endif>
        Paiements
    </a>
    @if($canCreate ?? false)
        <a href="{{ route('billing.payments.create') }}" @if(request()->routeIs('billing.payments.create')) aria-current="page" @endif>
            Enregistrer un paiement
        </a>
    @endif
    <a href="{{ route('billing.receivables.index') }}" @if(request()->routeIs('billing.receivables.*')) aria-current="page" @endif>
        Impayés &amp; échéances
    </a>
</nav>

<div>
    <h1>{{ __('purchase::purchase.approval_rules_title') }}</h1>
    <ul>
        @foreach ($rules as $rule)
            <li>{{ $rule->name }} ({{ $rule->min_amount }} - {{ $rule->max_amount ?? '∞' }} {{ $rule->currency }}) : {{ $rule->required_approvals }}</li>
        @endforeach
    </ul>
</div>

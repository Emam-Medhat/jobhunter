<div>
    <h1>{{ __('My plan') }}</h1>

    <section class="card" data-testid="my-plan" style="margin-bottom:12px">
        <h2 style="margin-top:0">{{ $plan->name }} <span class="badge">{{ __('current') }}</span></h2>
        <table class="table kv"><tbody>
            <tr><td>{{ __('Monthly AI credits') }}</td><td>{{ $plan->monthly_ai_credits }} <span class="muted">{{ __('(trial credits - not real money)') }}</span></td></tr>
            <tr><td>{{ __('Max CVs') }}</td><td>{{ $plan->max_cvs }}</td></tr>
            <tr><td>{{ __('AI features included') }}</td><td>{{ $plan->features === null ? __('all') : collect($plan->features)->map(fn ($f) => \App\Support\Labels::label('ai_feature', $f))->implode(', ') }}</td></tr>
            @if($subscription)<tr><td>{{ __('Period') }}</td><td><bdi dir="ltr">{{ $subscription->starts_at->toDateString() }}</bdi> {{ __('to') }} <bdi dir="ltr">{{ $subscription->ends_at?->toDateString() ?? __('open-ended') }}</bdi></td></tr>@endif
            @if($credits !== null)<tr><td>{{ __('Credit balance') }}</td><td>{{ $credits }} <span class="muted">{{ __('trial credits') }}</span></td></tr>@endif
            <tr><td>{{ __('Price') }}</td><td class="muted">{{ __('Prices are not decided yet; nothing is charged.') }}</td></tr>
        </tbody></table>
    </section>


    <section class="card" data-testid="plan-comparison" style="margin-bottom:12px">
        <h2 style="margin-top:0">{{ __('Compare plans') }}</h2>
        <table class="table stack"><thead><tr><th>{{ __('Plan') }}</th><th>{{ __('Monthly AI credits') }}</th><th>{{ __('Max CVs') }}</th><th>{{ __('AI features') }}</th><th>{{ __('Price') }}</th></tr></thead><tbody>
        @foreach($allPlans as $p)
            <tr>
                <td data-label="{{ __('Plan') }}">{{ $p->name }} @if($p->id === $plan->id)<span class="badge">{{ __('current') }}</span>@endif</td>
                <td data-label="{{ __('Monthly AI credits') }}">{{ $p->monthly_ai_credits }}</td>
                <td data-label="{{ __('Max CVs') }}">{{ $p->max_cvs }}</td>
                <td data-label="{{ __('AI features') }}">{{ $p->features === null ? __('all') : collect($p->features)->map(fn ($f) => \App\Support\Labels::label('ai_feature', $f))->implode(', ') }}</td>
                <td class="muted" data-label="{{ __('Price') }}">{{ __('not set') }}</td>
            </tr>
        @endforeach
        </tbody></table>
    </section>

    <section class="card" data-testid="plan-rights" style="margin-bottom:12px">
        <h2 style="margin-top:0">{{ __('Your rights') }}</h2>
        <ul>
            <li>{{ __('Nothing is charged. Prices are not set and no payment provider is connected.') }}</li>
            <li>{{ __('All credits are trial/test credits. They are not real money and cannot be bought, sold or refunded.') }}</li>
            <li>{{ __('Your plan can be changed or cancelled by an administrator; no payment obligation exists either way.') }}</li>
            <li>{{ __('Invoices below are internal records only, with no amount due, until payments are explicitly approved.') }}</li>
        </ul>
    </section>
    <section class="card" data-testid="my-invoices">
        <h2 style="margin-top:0">{{ __('Invoices') }}</h2>
        <table class="table"><thead><tr><th>{{ __('Number') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th>{{ __('Issued') }}</th></tr></thead><tbody>
        @forelse($invoices as $i)
            <tr><td><code>{{ $i->number }}</code></td>
                <td>{{ $i->amount_cents === null ? __('not set') : number_format($i->amount_cents / 100, 2).' '.$i->currency }}</td>
                <td>{{ \App\Support\Labels::label('invoice', $i->status) }}</td><td><bdi dir="ltr">{{ $i->issued_at->toDateString() }}</bdi></td></tr>
        @empty
            <tr><td colspan="4" class="muted">{{ __('No invoices.') }}</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>

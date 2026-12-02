<div>
    <h1>My plan</h1>

    <section class="card" data-testid="my-plan" style="margin-bottom:12px">
        <h2 style="margin-top:0">{{ $plan->name }} <span class="badge">current</span></h2>
        <table class="table"><tbody>
            <tr><td>Monthly AI credits</td><td>{{ $plan->monthly_ai_credits }} <span class="muted">(trial credits - not real money)</span></td></tr>
            <tr><td>Max CVs</td><td>{{ $plan->max_cvs }}</td></tr>
            <tr><td>AI features included</td><td>{{ $plan->features === null ? 'all' : collect($plan->features)->map(fn ($f) => $features[$f] ?? $f)->implode(', ') }}</td></tr>
            @if($subscription)<tr><td>Period</td><td>{{ $subscription->starts_at->toDateString() }} to {{ $subscription->ends_at?->toDateString() ?? 'open-ended' }}</td></tr>@endif
            @if($credits !== null)<tr><td>Credit balance</td><td>{{ $credits }} <span class="muted">trial credits</span></td></tr>@endif
            <tr><td>Price</td><td class="muted">Prices are not decided yet; nothing is charged.</td></tr>
        </tbody></table>
    </section>


    <section class="card" data-testid="plan-comparison" style="margin-bottom:12px">
        <h2 style="margin-top:0">Compare plans</h2>
        <table class="table"><thead><tr><th>Plan</th><th>Monthly AI credits</th><th>Max CVs</th><th>AI features</th><th>Price</th></tr></thead><tbody>
        @foreach($allPlans as $p)
            <tr>
                <td>{{ $p->name }} @if($p->id === $plan->id)<span class="badge">current</span>@endif</td>
                <td>{{ $p->monthly_ai_credits }}</td>
                <td>{{ $p->max_cvs }}</td>
                <td>{{ $p->features === null ? 'all' : collect($p->features)->map(fn ($f) => $features[$f] ?? $f)->implode(', ') }}</td>
                <td class="muted">not set</td>
            </tr>
        @endforeach
        </tbody></table>
    </section>

    <section class="card" data-testid="plan-rights" style="margin-bottom:12px">
        <h2 style="margin-top:0">Your rights</h2>
        <ul>
            <li>Nothing is charged. Prices are not set and no payment provider is connected.</li>
            <li>All credits are trial/test credits. They are not real money and cannot be bought, sold or refunded.</li>
            <li>Your plan can be changed or cancelled by an administrator; no payment obligation exists either way.</li>
            <li>Invoices below are internal records only, with no amount due, until payments are explicitly approved.</li>
        </ul>
    </section>
    <section class="card" data-testid="my-invoices">
        <h2 style="margin-top:0">Invoices</h2>
        <table class="table"><thead><tr><th>Number</th><th>Amount</th><th>Status</th><th>Issued</th></tr></thead><tbody>
        @forelse($invoices as $i)
            <tr><td><code>{{ $i->number }}</code></td>
                <td>{{ $i->amount_cents === null ? 'not set' : number_format($i->amount_cents / 100, 2).' '.$i->currency }}</td>
                <td>{{ $i->status }}</td><td>{{ $i->issued_at->toDateString() }}</td></tr>
        @empty
            <tr><td colspan="4" class="muted">No invoices.</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>

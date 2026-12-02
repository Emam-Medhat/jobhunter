<div>
    <h1>Invoices</h1>
    <p class="muted">Internal records only. "Mark paid" records that payment was received outside the system; no money moves here. Amounts are empty while plan prices are undecided.</p>
    @if($message)<p role="status" class="notice" data-testid="invoices-message">{{ $message }}</p>@endif

    <section class="card" style="margin-bottom:12px" data-testid="invoice-issue">
        <h2 style="margin-top:0">Issue an invoice for an active subscription</h2>
        @forelse($activeSubs as $s)
            <p>{{ $s->user?->email }} · {{ $s->plan->code }} · ends {{ $s->ends_at?->toDateString() ?? '-' }}
                <button type="button" wire:click="issue({{ $s->id }})" data-testid="issue-{{ $s->id }}">Issue invoice</button></p>
        @empty
            <p class="muted">No active subscriptions.</p>
        @endforelse
    </section>

    <section class="card" data-testid="invoice-list">
        <h2 style="margin-top:0">Invoices</h2>
        <table class="table"><thead><tr><th>Number</th><th>User</th><th>Plan</th><th>Amount</th><th>Status</th><th>Issued</th><th></th></tr></thead><tbody>
        @forelse($invoices as $i)
            <tr><td><code>{{ $i->number }}</code></td><td>{{ $i->user?->email }}</td><td>{{ $i->subscription?->plan?->code }}</td>
                <td>{{ $i->amount_cents === null ? 'not set' : number_format($i->amount_cents / 100, 2).' '.$i->currency }}</td>
                <td>{{ $i->status }}</td><td>{{ $i->issued_at->toDateString() }}</td>
                <td>@if($i->status === 'open')
                    <button type="button" wire:click="markPaid({{ $i->id }})" data-testid="paid-{{ $i->id }}">Mark paid</button>
                    <button type="button" wire:click="void({{ $i->id }})" class="muted" data-testid="void-{{ $i->id }}">Void</button>
                @endif</td></tr>
        @empty
            <tr><td colspan="7" class="muted">No invoices yet.</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>

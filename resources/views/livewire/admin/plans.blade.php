<div>
    <h1>Plans and subscriptions</h1>
    <p class="muted">Internal only: assigning a plan is a manual admin action. No payment provider is connected and no price is final (all prices are unset by design).</p>
    @if($message)<p role="status" class="notice" data-testid="plans-message">{{ $message }}</p>@endif

    <section class="card" data-testid="plan-catalogue" style="margin-bottom:12px">
        <h2 style="margin-top:0">Catalogue</h2>
        <table class="table"><thead><tr><th>Plan</th><th>Monthly AI credits</th><th>Max CVs</th><th>Features</th><th>Price</th></tr></thead><tbody>
        @foreach($plans as $p)
            <tr><td>{{ $p->name }} ({{ $p->code }})</td><td>{{ $p->monthly_ai_credits }}</td><td>{{ $p->max_cvs }}</td>
                <td>{{ $p->features === null ? 'all' : implode(', ', $p->features) }}</td>
                <td class="muted">{{ $p->price_cents === null ? 'not set yet' : number_format($p->price_cents / 100, 2).' '.$p->currency }}</td></tr>
        @endforeach
        </tbody></table>
    </section>

    <section class="card" style="margin-bottom:12px" data-testid="plan-assign">
        <h2 style="margin-top:0">Assign a plan (internal)</h2>
        <p>
            <input type="email" wire:model="assignEmail" placeholder="user@email" aria-label="User email">
            <select wire:model="assignPlan" aria-label="Plan">
                @foreach($plans as $p)<option value="{{ $p->code }}">{{ $p->name }}</option>@endforeach
            </select>
            <button type="button" wire:click="assign" data-testid="assign-plan">Assign</button>
        </p>
        @error('assignEmail')<p class="muted" role="alert">{{ $message }}</p>@enderror
    </section>

    <section class="card" data-testid="subscription-list">
        <h2 style="margin-top:0">Subscriptions</h2>
        <table class="table"><thead><tr><th>User</th><th>Plan</th><th>Status</th><th>Starts</th><th>Ends</th><th></th></tr></thead><tbody>
        @forelse($subs as $s)
            <tr><td>{{ $s->user?->email }}</td><td>{{ $s->plan->code }}</td><td>{{ $s->status }}</td>
                <td>{{ $s->starts_at->toDateString() }}</td><td>{{ $s->ends_at?->toDateString() ?? '-' }}</td>
                <td>@if($s->status === 'active')<button type="button" wire:click="cancel({{ $s->id }})" class="muted" data-testid="cancel-sub-{{ $s->id }}">Cancel</button>@endif</td></tr>
        @empty
            <tr><td colspan="6" class="muted">No subscriptions yet.</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>

<div>
    <h1>AI usage and cost</h1>
    <p class="muted">Last 30 days, from real requests recorded by this server. Only counts, timings and errors are stored: never prompts, CV text or keys. Costs are estimates from the prices entered on System settings; a call with no price entered is counted as "not priced".</p>
    <div class="card" data-testid="ai-usage-table"><div class="table-wrap"><table><thead><tr><th>Provider</th><th>Model</th><th>Calls</th><th>Succeeded</th><th>Failed</th><th>As fallback</th><th>Tokens in</th><th>Tokens out</th><th>Avg latency</th><th>Estimated cost (USD)</th></tr></thead><tbody>
        @forelse($rows as $r)<tr wire:key="u-{{ $r->provider }}-{{ $r->model }}"><td>{{ $r->provider }}</td><td>{{ $r->model }}</td><td>{{ $r->calls }}</td><td>{{ $r->ok }}</td><td>{{ $r->failed }}</td><td>{{ $r->fallback_calls }}</td><td>{{ number_format($r->tin) }}</td><td>{{ number_format($r->tout) }}</td><td>{{ round($r->latency) }} ms</td>
            <td>{{ $r->cost === null ? 'not priced' : number_format($r->cost, 4) }}@if($r->unpriced > 0 && $r->cost !== null) <small class="muted">({{ $r->unpriced }} calls not priced)</small>@endif</td></tr>
        @empty<tr><td colspan="10" class="muted">No AI requests recorded yet.</td></tr>@endforelse
    </tbody></table></div></div>
    <div class="card" data-testid="ai-provider-health"><h2>Provider health (most recent call)</h2>
        @forelse($providerHealth as $provider => $r)<p>{{ $provider }}: last call {{ $r->created_at }} · {{ $r->outcome }}@if($r->error_kind) ({{ $r->error_kind }})@endif · {{ $r->latency_ms }} ms</p>@empty<p class="muted">No AI requests recorded yet; providers are unverified until real keys are entered and ai:check runs.</p>@endforelse</div>
    <div class="card"><h2>Failures by kind</h2>
        @forelse($failures as $e)<p>{{ $e->provider }}: {{ $e->error_kind }} x {{ $e->n }}</p>@empty<p class="muted">None.</p>@endforelse</div>
    <div class="card"><h2>Recent requests</h2>
        @forelse($recent as $r)<p>{{ $r->created_at }} · {{ $r->feature }} · {{ $r->provider }} · {{ $r->outcome }}@if($r->error_kind) ({{ $r->error_kind }})@endif @if($r->fallback)· fallback @endif· {{ $r->latency_ms }} ms</p>@empty<p class="muted">None.</p>@endforelse</div>
    <div class="card" data-testid="ai-features"><h2>Features (30 days)</h2>
        @forelse($results as $r)<p>{{ \App\Services\Ai\Features\AiFeatures::LABELS[$r->feature] ?? $r->feature }}: {{ $r->n }} requests, {{ $r->ok }} ok, {{ $r->failed }} failed, {{ $r->credits }} credits charged</p>@empty<p class="muted">None.</p>@endforelse</div>
    <div class="card" data-testid="ai-credits"><h2>AI credits</h2>
        <p class="muted">Internal balance, not money. Enter a negative number to remove credits.</p>
        @if($message)<p role="status" class="ok">{{ $message }}</p>@endif
        <form wire:submit="grant"><label>User email <input type="email" wire:model="grantEmail" aria-label="User email"></label> <label>Credits <input type="number" wire:model="grantAmount" aria-label="Credits"></label> <button type="submit">Apply</button>
        @error('grantEmail')<p class="error">{{ $message }}</p>@enderror @error('grantAmount')<p class="error">{{ $message }}</p>@enderror</form>
        @foreach($credits as $c)<p>{{ $c->created_at }} · {{ $c->email }} · {{ $c->delta > 0 ? '+' : '' }}{{ $c->delta }} → {{ $c->balance_after }} · {{ $c->reason }}</p>@endforeach</div>
</div>

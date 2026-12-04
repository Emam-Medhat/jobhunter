<div>
    <h1>{{ __('AI usage and cost') }}</h1>
    <p class="muted">{{ __('Last 30 days, from real requests recorded by this server. Only counts, timings and errors are stored: never prompts, CV text or keys. Costs are estimates from the prices entered on System settings; a call with no price entered is counted as "not priced".') }}</p>
    <div class="card" data-testid="ai-usage-table"><div class="table-wrap"><table><thead><tr><th>{{ __('Provider') }}</th><th>{{ __('Model') }}</th><th>{{ __('Calls') }}</th><th>{{ __('Succeeded') }}</th><th>{{ __('Failed') }}</th><th>{{ __('As fallback') }}</th><th>{{ __('Tokens in') }}</th><th>{{ __('Tokens out') }}</th><th>{{ __('Avg latency') }}</th><th>{{ __('Estimated cost (USD)') }}</th></tr></thead><tbody>
        @forelse($rows as $r)<tr wire:key="u-{{ $r->provider }}-{{ $r->model }}"><td>{{ $r->provider }}</td><td>{{ $r->model }}</td><td>{{ $r->calls }}</td><td>{{ $r->ok }}</td><td>{{ $r->failed }}</td><td>{{ $r->fallback_calls }}</td><td>{{ number_format($r->tin) }}</td><td>{{ number_format($r->tout) }}</td><td>{{ round($r->latency) }} {{ __('ms') }}</td>
            <td>{{ $r->cost === null ? 'not priced' : number_format($r->cost, 4) }}@if($r->unpriced > 0 && $r->cost !== null) <small class="muted">({{ $r->unpriced }} {{ __('calls not priced)') }}</small>@endif</td></tr>
        @empty<tr><td colspan="10" class="muted">{{ __('No AI requests recorded yet.') }}</td></tr>@endforelse
    </tbody></table></div></div>
    <div class="card" data-testid="ai-provider-health"><h2>{{ __('Provider health (most recent call)') }}</h2>
        @forelse($providerHealth as $provider => $r)<p>{{ $provider }}{{ __(': last call') }} {{ $r->created_at }} · {{ \App\Support\Labels::label('ai', $r->outcome) }}@if($r->error_kind) ({{ \App\Support\Labels::label('ai_error', $r->error_kind) }})@endif · {{ $r->latency_ms }} {{ __('ms') }}</p>@empty<p class="muted">{{ __('No AI requests recorded yet; providers are unverified until real keys are entered and ai:check runs.') }}</p>@endforelse</div>
    <div class="card"><h2>{{ __('Failures by kind') }}</h2>
        @forelse($failures as $e)<p>{{ $e->provider }}: {{ \App\Support\Labels::label('ai_error', $e->error_kind) }} {{ __('x') }} {{ $e->n }}</p>@empty<p class="muted">{{ __('None.') }}</p>@endforelse</div>
    <div class="card"><h2>{{ __('Recent requests') }}</h2>
        @forelse($recent as $r)<p>{{ $r->created_at }} · {{ \App\Support\Labels::label('ai_feature', $r->feature) }} · {{ $r->provider }} · {{ \App\Support\Labels::label('ai', $r->outcome) }}@if($r->error_kind) ({{ \App\Support\Labels::label('ai_error', $r->error_kind) }})@endif @if($r->fallback){{ __('· fallback') }} @endif· {{ $r->latency_ms }} {{ __('ms') }}</p>@empty<p class="muted">{{ __('None.') }}</p>@endforelse</div>
    <div class="card" data-testid="ai-features"><h2>{{ __('Features (30 days)') }}</h2>
        @forelse($results as $r)<p>{{ \App\Support\Labels::label('ai_feature', $r->feature) }}: {{ $r->n }} {{ __('requests,') }} {{ $r->ok }} {{ __('ok,') }} {{ $r->failed }} {{ __('failed,') }} {{ $r->credits }} {{ __('credits charged') }}</p>@empty<p class="muted">{{ __('None.') }}</p>@endforelse</div>
    <div class="card" data-testid="ai-credits"><h2>{{ __('AI credits') }}</h2>
        <p class="muted">{{ __('Internal balance, not money. Enter a negative number to remove credits.') }}</p>
        @if($message)<p role="status" class="ok">{{ $message }}</p>@endif
        <form wire:submit="grant"><label>{{ __('User email') }} <input type="email" wire:model="grantEmail" aria-label="{{ __('User email') }}"></label> <label>{{ __('Credits') }} <input type="number" wire:model="grantAmount" aria-label="{{ __('Credits') }}"></label> <button type="submit">{{ __('Apply') }}</button>
        @error('grantEmail')<p class="error">{{ $message }}</p>@enderror @error('grantAmount')<p class="error">{{ $message }}</p>@enderror</form>
        @foreach($credits as $c)<p>{{ $c->created_at }} · {{ \App\Services\Admin\StaffDataAccess::maskEmail($c->email) }} · {{ $c->delta > 0 ? '+' : '' }}{{ $c->delta }} <span class="arrow" aria-hidden="true">&rarr;</span> {{ $c->balance_after }} · {{ $c->reason }}</p>@endforeach</div>
</div>

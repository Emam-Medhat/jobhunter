<div>
    <h1>{{ __('Plans and subscriptions') }}</h1>
    <p class="muted">{{ __('Internal only: assigning a plan is a manual admin action. No payment provider is connected and no price is final (all prices are unset by design).') }}</p>
    @if($message)<p role="status" class="notice" data-testid="plans-message">{{ $message }}</p>@endif

    <section class="card" data-testid="plan-catalogue" style="margin-bottom:12px">
        <h2 style="margin-top:0">{{ __('Catalogue') }}</h2>
        <table class="table"><thead><tr><th>{{ __('Plan') }}</th><th>{{ __('Monthly AI credits') }}</th><th>{{ __('Max CVs') }}</th><th>{{ __('Features') }}</th><th>{{ __('Price') }}</th></tr></thead><tbody>
        @foreach($plans as $p)
            <tr><td>{{ __($p->name) }} (<bdi dir="ltr">{{ $p->code }}</bdi>)</td><td>{{ $p->monthly_ai_credits }}</td><td>{{ $p->max_cvs }}</td>
                <td>{{ $p->features === null ? __('all') : collect($p->features)->map(fn ($f) => \App\Support\Labels::label('ai_feature', $f))->implode(', ') }}</td>
                <td class="muted">{{ $p->price_cents === null ? __('not set yet') : number_format($p->price_cents / 100, 2).' '.$p->currency }}</td></tr>
        @endforeach
        </tbody></table>
    </section>

    <section class="card" style="margin-bottom:12px" data-testid="plan-assign">
        <h2 style="margin-top:0">{{ __('Assign a plan (internal)') }}</h2>
        <p>
            <input type="email" wire:model="assignEmail" placeholder="user@email" aria-label="{{ __('User email') }}">
            <select wire:model="assignPlan" aria-label="{{ __('Plan') }}">
                @foreach($plans as $p)<option value="{{ $p->code }}">{{ __($p->name) }}</option>@endforeach
            </select>
            <button type="button" wire:click="assign" data-testid="assign-plan">{{ __('Assign') }}</button>
        </p>
        @error('assignEmail')<p class="muted" role="alert">{{ $message }}</p>@enderror
    </section>

    <section class="card" data-testid="subscription-list">
        <h2 style="margin-top:0">{{ __('Subscriptions') }}</h2>
        <table class="table"><thead><tr><th>{{ __('User') }}</th><th>{{ __('Plan') }}</th><th>{{ __('Status') }}</th><th>{{ __('Starts') }}</th><th>{{ __('Ends') }}</th><th></th></tr></thead><tbody>
        @forelse($subs as $s)
            <tr><td>{{ \App\Services\Admin\StaffDataAccess::maskEmail($s->user?->email) }}</td><td>{{ __($s->plan->name) }}</td><td>{{ \App\Support\Labels::label('subscription', $s->status) }}</td>
                <td><bdi dir="ltr">{{ $s->starts_at->toDateString() }}</bdi></td><td><bdi dir="ltr">{{ $s->ends_at?->toDateString() ?? '-' }}</bdi></td>
                <td>@if($s->status === 'active')<button type="button" wire:click="cancel({{ $s->id }})" class="muted" data-testid="cancel-sub-{{ $s->id }}">{{ __('Cancel') }}</button>@endif</td></tr>
        @empty
            <tr><td colspan="6" class="muted">{{ __('No subscriptions yet.') }}</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>

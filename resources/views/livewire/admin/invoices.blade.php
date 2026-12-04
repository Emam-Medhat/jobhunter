<div>
    <h1>{{ __('Invoices') }}</h1>
    <p class="muted">{{ __('Internal records only. "Mark paid" records that payment was received outside the system; no money moves here. Amounts are empty while plan prices are undecided.') }}</p>
    @if($message)<p role="status" class="notice" data-testid="invoices-message">{{ $message }}</p>@endif

    <section class="card" style="margin-bottom:12px" data-testid="invoice-issue">
        <h2 style="margin-top:0">{{ __('Issue an invoice for an active subscription') }}</h2>
        @forelse($activeSubs as $s)
            <p>{{ \App\Services\Admin\StaffDataAccess::maskEmail($s->user?->email) }} · {{ __($s->plan->name) }} {{ __('· ends') }} <bdi dir="ltr">{{ $s->ends_at?->toDateString() ?? '-' }}</bdi>
                <button type="button" wire:click="issue({{ $s->id }})" data-testid="issue-{{ $s->id }}">{{ __('Issue invoice') }}</button></p>
        @empty
            <p class="muted">{{ __('No active subscriptions.') }}</p>
        @endforelse
    </section>

    <section class="card" data-testid="invoice-list">
        <h2 style="margin-top:0">{{ __('Invoices') }}</h2>
        <table class="table"><thead><tr><th>{{ __('Number') }}</th><th>{{ __('User') }}</th><th>{{ __('Plan') }}</th><th>{{ __('Amount') }}</th><th>{{ __('Status') }}</th><th>{{ __('Issued') }}</th><th></th></tr></thead><tbody>
        @forelse($invoices as $i)
            <tr><td><code>{{ $i->number }}</code></td><td>{{ \App\Services\Admin\StaffDataAccess::maskEmail($i->user?->email) }}</td><td>{{ __($i->subscription?->plan?->name ?? '') }}</td>
                <td>{{ $i->amount_cents === null ? __('not set') : number_format($i->amount_cents / 100, 2).' '.$i->currency }}</td>
                <td>{{ \App\Support\Labels::label('invoice', $i->status) }}</td><td><bdi dir="ltr">{{ $i->issued_at->toDateString() }}</bdi></td>
                <td>@if($i->status === 'open')
                    <button type="button" wire:click="markPaid({{ $i->id }})" data-testid="paid-{{ $i->id }}">{{ __('Mark paid') }}</button>
                    <button type="button" wire:click="void({{ $i->id }})" class="muted" data-testid="void-{{ $i->id }}">{{ __('Void') }}</button>
                @endif</td></tr>
        @empty
            <tr><td colspan="7" class="muted">{{ __('No invoices yet.') }}</td></tr>
        @endforelse
        </tbody></table>
    </section>
</div>

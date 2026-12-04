<div>
    <h1>{{ __('Job sources') }}</h1>
    <p class="muted">{{ __('A source runs on schedule only when it is enabled here. Limits marked "provider" come from the provider\'s documentation. Limits marked "ours" are conservative choices we made and are not provider limits.') }}</p>
    @if($message)<p role="status" class="notice" data-testid="source-message">{{ $message }}</p>@endif
    @if($sources->isEmpty())
        <p class="notice" role="status" data-testid="no-sources">{{ __('No sources are seeded yet. Run') }} <code>{{ __('php artisan db:seed --class=SourceSeeder') }}</code>{{ __(', then') }} <code>{{ __('php artisan jobs:first-import') }}</code>.</p>
    @elseif($sources->every(fn ($s) => ! $s->last_success_at))
        <div class="card" data-testid="first-import-hint">
            <h2>{{ __('Nothing has been fetched yet') }}</h2>
            <p class="muted">{{ __('A fresh install has an empty job catalogue. One command loads real jobs from the sources that need no key: Remote OK, Remotive, and the approved Greenhouse and Lever boards.') }}</p>
            <pre><code>{{ __('php artisan jobs:first-import') }}</code></pre>
            <p class="muted">{{ __('It runs on demand only: nothing is scheduled and no source is enabled by it. USAJOBS and Jooble need your own key (add it under Credentials). Adzuna and EURES need provider approval before they can be used at all.') }}</p>
        </div>
    @endif
    <table class="table"><thead><tr><th>{{ __('Source') }}</th><th>{{ __('Status') }}</th><th>{{ __('Credentials') }}</th><th>{{ __('Limit') }}</th><th>{{ __('Last success') }}</th><th>{{ __('Last error') }}</th><th>{{ __('Next run') }}</th><th></th></tr></thead><tbody>
    @foreach($sources as $s)
        <tr wire:key="src-{{ $s->id }}" data-source="{{ $s->key }}">
            <td><strong>{{ $s->name }}</strong></td>
            <td>{{ $s->status }} / <span data-testid="enabled-{{ $s->key }}">{{ $s->enabled ? __('enabled') : __('disabled') }}</span></td>
            <td>{{ str_replace('_', ' ', $s->credentials_status) }}</td>
            <td>{{ $s->max_requests_per_day ? $s->max_requests_per_day.'/day' : 'none set' }}{{ __(', every') }} {{ $s->poll_interval_minutes }} {{ __('min (') }}{{ $s->limit_basis === 'documented' ? 'provider' : 'ours' }})<br><small class="muted">{{ $s->limit_note }}</small></td>
            <td>{{ $s->last_success_at?->toDateTimeString() ?? 'never' }}</td>
            <td>{{ $s->last_error ?: 'none' }}@if($s->retry_after_until?->isFuture())<br><small>{{ __('Waiting until') }} {{ $s->retry_after_until->toDateTimeString() }} {{ __('(provider asked us to wait)') }}</small>@endif</td>
            <td>{{ $s->enabled ? $s->nextRunAt()?->toDateTimeString() : 'not scheduled' }}</td>
            <td><button type="button" wire:click="toggle({{ $s->id }})">{{ $s->enabled ? 'Disable' : 'Enable' }}</button></td>
        </tr>
    @endforeach
    </tbody></table>
</div>

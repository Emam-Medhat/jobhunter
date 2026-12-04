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
    @if($sources->contains(fn ($s) => $s->backfill_state === 'in_progress' && $s->backfill_updated_at?->gt(now()->subMinutes(2))))<div wire:poll.10s></div>@endif
    <div class="table-wrap"><table class="table sources-table"><thead><tr><th>{{ __('Source') }}</th><th>{{ __('Status') }}</th><th>{{ __('Credentials') }}</th><th>{{ __('Limit') }}</th><th>{{ __('Last run') }}</th><th>{{ __('Errors (7 days)') }}</th><th>{{ __('Last error') }}</th><th>{{ __('Next run') }}</th><th></th></tr></thead><tbody>
    @foreach($sources as $s)
        <tr wire:key="src-{{ $s->id }}" data-source="{{ $s->key }}">
            <td><strong>{{ $s->name }}</strong></td>
            <td>{{ \App\Support\Labels::label('source', $s->status) }} / <span data-testid="enabled-{{ $s->key }}">{{ $s->enabled ? __('enabled') : __('disabled') }}</span></td>
            <td>{{ \App\Support\Labels::label('credentials', $s->credentials_status) }}</td>
            <td style="min-width:9rem">{{ $s->max_requests_per_day ? $s->max_requests_per_day.__('/day') : __('none set') }}{{ __(', every') }} {{ $s->poll_interval_minutes }} {{ __('min (') }}{{ $s->limit_basis === 'documented' ? __('provider') : __('ours') }})@if($s->limit_note)<details><summary class="muted"><small>{{ __('Limit note') }}</small></summary><small class="muted">{{ $s->limit_note }}</small></details>@endif</td>
            <td data-testid="lastrun-{{ $s->key }}" style="min-width:9rem">@if($l = $last[$s->id])<bdi dir="ltr">{{ \Illuminate\Support\Carbon::parse($l->started_at)->toDateTimeString() }}</bdi><br><small>{{ __($l->outcome) }}: {{ __('fetched') }} {{ $l->fetched_count }}, {{ __('added') }} {{ $l->created_count }}, {{ __('duplicates') }} {{ $l->merged_count }}, {{ __('refreshed') }} {{ $l->updated_count }}, {{ __('rejected') }} {{ $l->rejected_count }}</small>@else{{ __('never run') }}@endif
                @if($s->backfill_state)<br><small data-testid="backfill-progress-{{ $s->key }}">{{ __('Backfill') }}: {{ $s->backfill_state === 'complete' ? __('complete') : __('in progress') }}, {{ $s->backfill_pages }} {{ __('pages') }}, {{ __('added') }} {{ $s->backfill_added }}, {{ __('duplicates') }} {{ $s->backfill_merged }}, {{ __('expired skipped') }} {{ $s->backfill_expired }}@if($s->backfill_updated_at), <bdi dir="ltr">{{ $s->backfill_updated_at->toDateTimeString() }}</bdi>@endif</small>@endif<br><small class="muted">{{ __('Last success') }}: @if($s->last_success_at)<bdi dir="ltr">{{ $s->last_success_at->toDateTimeString() }}</bdi>@else{{ __('not yet') }}@endif</small></td>
            <td data-testid="errors-{{ $s->key }}">{{ $errors[$s->id] }}</td>
            <td>{{ $s->last_error ?: __('none') }}@if($s->retry_after_until?->isFuture())<br><small>{{ __('Waiting until') }} <bdi dir="ltr">{{ $s->retry_after_until->toDateTimeString() }}</bdi> {{ __('(provider asked us to wait)') }}</small>@endif</td>
            <td>@if($s->enabled)<bdi dir="ltr">{{ $s->nextRunAt()?->toDateTimeString() }}</bdi>@else{{ __('not scheduled') }}@endif</td>
            <td style="min-width:10rem"><button type="button" style="display:block;margin-bottom:.4rem" wire:click="toggle({{ $s->id }})">{{ $s->enabled ? __('Disable') : __('Enable') }}</button>
                @if($s->key === 'himalayas')<button type="button" class="btn secondary" style="display:block;margin-bottom:.4rem" data-testid="backfill-{{ $s->key }}" wire:click="backfill({{ $s->id }})">{{ $s->backfill_state === 'complete' ? __('Backfill again') : __('Continue backfill') }}</button>@endif
                <button type="button" class="btn secondary" data-testid="run-{{ $s->key }}" wire:click="runNow({{ $s->id }})" wire:loading.attr="disabled" wire:target="runNow({{ $s->id }})">{{ __('Run now') }}</button></td>
        </tr>
    @endforeach
    </tbody></table></div>
</div>

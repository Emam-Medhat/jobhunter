<div>
    <h1>{{ __('Market intelligence') }}</h1>
    <p class="muted">{{ __('Counts and averages over the jobs on this site. No external data, no estimates beyond the stated-period USD salaries from Phase A.') }}</p>
    @if($message)<p role="status" class="notice" data-testid="market-message">{{ $message }}</p>@endif
    @if($isAdmin)<p><button type="button" wire:click="compute" data-testid="compute-snapshot">{{ __('Compute snapshot now') }}</button></p>@endif
    @if(!$snapshot)
        <p class="muted" data-testid="no-snapshot">{{ __('No snapshot yet.') }}</p>
    @else
        <p class="muted" data-testid="snapshot-meta">{{ __('Snapshot #') }}{{ $snapshot->id }} {{ __('from') }} {{ \App\Support\Dates::format($snapshot->computed_at) }} · {{ $snapshot->active_jobs }} {{ __('active jobs') }}</p>

        <section class="card" data-testid="market-overview">
            <h2>{{ __('Overview') }}</h2>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
                <div>
                    <h3>{{ __('Jobs by country') }}</h3>
                    <dl style="display:grid;grid-template-columns:1fr max-content;gap:2px 12px">
                        @foreach($snapshot->payload['overview']['by_country'] as $c => $n)<dt>{{ $c }}</dt><dd>{{ $n }}</dd>@endforeach
                    </dl>
                    @if(empty($snapshot->payload['overview']['by_country']))<p class="muted">{{ __('No country data.') }}</p>@endif
                </div>
                <div>
                    <h3>{{ __('Workplace type') }}</h3>
                    <dl style="display:grid;grid-template-columns:1fr max-content;gap:2px 12px">
                        @foreach($snapshot->payload['overview']['by_workplace'] as $w => $n)<dt>{{ \App\Support\Labels::label('workplace', $w) }}</dt><dd>{{ $n }}</dd>@endforeach
                    </dl>
                </div>
                <div>
                    <h3>{{ __('New jobs per week') }}</h3>
                    <dl style="display:grid;grid-template-columns:1fr max-content;gap:2px 12px">
                        @foreach($snapshot->payload['overview']['new_per_week'] as $w)<dt>{{ __('Week of') }} {{ $w['week'] }}</dt><dd>{{ $w['new'] }}</dd>@endforeach
                    </dl>
                </div>
                <div>
                    <h3>{{ __('Most open roles') }}</h3>
                    <dl style="display:grid;grid-template-columns:1fr max-content;gap:2px 12px">
                        @foreach($snapshot->payload['overview']['top_companies'] as $co => $n)<dt>{{ $co }}</dt><dd>{{ $n }}</dd>@endforeach
                    </dl>
                </div>
            </div>
        </section>

        <section class="card" data-testid="market-skills">
            <h2>{{ __('Skills in demand') }}</h2>
            <p class="muted">{{ __('Active job texts naming each skill (from our known skill list, the same one matching uses).') }}</p>
            <dl style="display:grid;grid-template-columns:1fr max-content;gap:2px 12px;max-width:480px">
                @foreach($snapshot->payload['skills'] as $skill => $n)<dt>{{ $skill }}</dt><dd>{{ $n }}</dd>@endforeach
            </dl>
            @if(empty($snapshot->payload['skills']))<p class="muted">{{ __('No skills found in active jobs.') }}</p>@endif
        </section>

        <section class="card" data-testid="market-salaries">
            <h2>{{ __('Salary benchmarks (USD per year)') }}</h2>
            <p class="muted">{{ __('Only jobs whose posting states a salary and a pay period, converted with the stored rate. Titles with fewer than 2 such jobs are excluded.') }}</p>
            @if(empty($snapshot->payload['salaries']))
                <p class="muted">{{ __('Not enough salary data yet.') }}</p>
            @else
                <table>
                    <thead><tr><th>{{ __('Title') }}</th><th>{{ __('Jobs') }}</th><th>{{ __('Min') }}</th><th>{{ __('Median') }}</th><th>{{ __('Max') }}</th></tr></thead>
                    <tbody>
                        @foreach($snapshot->payload['salaries'] as $r)
                            <tr><td>{{ $r['title'] }}</td><td>{{ $r['jobs'] }}</td><td>${{ number_format($r['min']) }}</td><td>${{ number_format($r['median']) }}</td><td>${{ number_format($r['max']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>
    @endif
</div>

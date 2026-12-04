<div>
    <h1>Market intelligence</h1>
    <p class="muted">Counts and averages over the jobs on this site. No external data, no estimates beyond the stated-period USD salaries from Phase A.</p>
    @if($message)<p role="status" class="notice" data-testid="market-message">{{ $message }}</p>@endif
    @if($isAdmin)<p><button type="button" wire:click="compute" data-testid="compute-snapshot">Compute snapshot now</button></p>@endif
    @if(!$snapshot)
        <p class="muted" data-testid="no-snapshot">No snapshot yet.</p>
    @else
        <p class="muted" data-testid="snapshot-meta">Snapshot #{{ $snapshot->id }} from {{ \App\Support\Dates::format($snapshot->computed_at) }} · {{ $snapshot->active_jobs }} active jobs</p>

        <section class="card" data-testid="market-overview">
            <h2>Overview</h2>
            <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px">
                <div>
                    <h3>Jobs by country</h3>
                    <dl style="display:grid;grid-template-columns:1fr max-content;gap:2px 12px">
                        @foreach($snapshot->payload['overview']['by_country'] as $c => $n)<dt>{{ $c }}</dt><dd>{{ $n }}</dd>@endforeach
                    </dl>
                    @if(empty($snapshot->payload['overview']['by_country']))<p class="muted">No country data.</p>@endif
                </div>
                <div>
                    <h3>Workplace type</h3>
                    <dl style="display:grid;grid-template-columns:1fr max-content;gap:2px 12px">
                        @foreach($snapshot->payload['overview']['by_workplace'] as $w => $n)<dt>{{ ucfirst($w) }}</dt><dd>{{ $n }}</dd>@endforeach
                    </dl>
                </div>
                <div>
                    <h3>New jobs per week</h3>
                    <dl style="display:grid;grid-template-columns:1fr max-content;gap:2px 12px">
                        @foreach($snapshot->payload['overview']['new_per_week'] as $w)<dt>Week of {{ $w['week'] }}</dt><dd>{{ $w['new'] }}</dd>@endforeach
                    </dl>
                </div>
                <div>
                    <h3>Most open roles</h3>
                    <dl style="display:grid;grid-template-columns:1fr max-content;gap:2px 12px">
                        @foreach($snapshot->payload['overview']['top_companies'] as $co => $n)<dt>{{ $co }}</dt><dd>{{ $n }}</dd>@endforeach
                    </dl>
                </div>
            </div>
        </section>

        <section class="card" data-testid="market-skills">
            <h2>Skills in demand</h2>
            <p class="muted">Active job texts naming each skill (from our known skill list, the same one matching uses).</p>
            <dl style="display:grid;grid-template-columns:1fr max-content;gap:2px 12px;max-width:480px">
                @foreach($snapshot->payload['skills'] as $skill => $n)<dt>{{ $skill }}</dt><dd>{{ $n }}</dd>@endforeach
            </dl>
            @if(empty($snapshot->payload['skills']))<p class="muted">No skills found in active jobs.</p>@endif
        </section>

        <section class="card" data-testid="market-salaries">
            <h2>Salary benchmarks (USD per year)</h2>
            <p class="muted">Only jobs whose posting states a salary and a pay period, converted with the stored rate. Titles with fewer than 2 such jobs are excluded.</p>
            @if(empty($snapshot->payload['salaries']))
                <p class="muted">Not enough salary data yet.</p>
            @else
                <table>
                    <thead><tr><th>Title</th><th>Jobs</th><th>Min</th><th>Median</th><th>Max</th></tr></thead>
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

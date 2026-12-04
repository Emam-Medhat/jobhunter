<div>
    <h1>{{ __('Platform usage') }}</h1>
    <p class="muted">{{ __('Real aggregates from the database.') }}</p>

    <section class="card" data-testid="usage-totals" style="margin-bottom:12px">
        <h2 style="margin-top:0">{{ __('Totals') }}</h2>
        <table class="table"><tbody>
            <tr><td>{{ __('Users') }}</td><td>{{ $totals['users'] }} ({{ $totals['candidates'] }} {{ __('candidates)') }}</td></tr>
            <tr><td>{{ __('Jobs') }}</td><td>{{ $totals['jobs'] }} ({{ $totals['active_jobs'] }} {{ __('active)') }}</td></tr>
            <tr><td>{{ __('Companies') }}</td><td>{{ $totals['companies'] }}</td></tr>
            <tr><td>{{ __('Applications') }}</td><td>{{ $totals['applications'] }}</td></tr>
            <tr><td>{{ __('CVs') }}</td><td>{{ $totals['cvs'] }}</td></tr>
            <tr><td>{{ __('Notifications recorded') }}</td><td>{{ $totals['notifications_sent'] }}</td></tr>
            <tr><td>{{ __('AI calls (30 days)') }}</td><td>{{ $totals['ai_calls_30d'] }}</td></tr>
        </tbody></table>
    </section>

    <section class="card" data-testid="usage-applications" style="margin-bottom:12px">
        <h2 style="margin-top:0">{{ __('Applications by stage') }}</h2>
        <table class="table"><tbody>
        @forelse($applicationsByStatus as $status => $n)
            <tr><td>{{ $status }}</td><td>{{ $n }}</td></tr>
        @empty
            <tr><td class="muted">{{ __('No applications yet.') }}</td></tr>
        @endforelse
        </tbody></table>
    </section>

    <section class="card" data-testid="usage-daily">
        <h2 style="margin-top:0">{{ __('Operational report, last 14 days (from') }} {{ $since }})</h2>
        @foreach($daily as $label => $rows)
            <h3>{{ \Illuminate\Support\Str::headline($label) }}</h3>
            <table class="table"><tbody>
            @forelse($rows as $day => $n)
                <tr><td>{{ $day }}</td><td>{{ $n }}</td></tr>
            @empty
                <tr><td class="muted">{{ __('No activity in this period.') }}</td></tr>
            @endforelse
            </tbody></table>
        @endforeach
    </section>
</div>

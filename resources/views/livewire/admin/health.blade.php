<div>
    <h1>System health</h1>
    <p class="muted">Every value below is measured from the live system when this page renders; nothing is cached or sampled.</p>

    <div data-testid="health-checks">
    @foreach($checks as $name => $c)
        <section class="card" style="margin-bottom:12px">
            <h2 style="margin-top:0">{{ ucfirst($name) }} <span class="badge" data-testid="health-{{ $name }}">{{ $c['ok'] ? 'OK' : 'attention' }}</span></h2>
            <p class="muted" style="margin:0">{{ $c['detail'] }}</p>
        </section>
    @endforeach
    </div>

    <section class="card" data-testid="health-env">
        <h2 style="margin-top:0">Runtime</h2>
        <table class="table"><tbody>
            <tr><td>PHP</td><td>{{ $env['php'] }}</td></tr>
            <tr><td>Laravel</td><td>{{ $env['laravel'] }}</td></tr>
            <tr><td>Environment</td><td>{{ $env['env'] }} (debug {{ $env['debug'] }})</td></tr>
            <tr><td>Cache</td><td>{{ $env['cache'] }}</td></tr>
            <tr><td>Session</td><td>{{ $env['session'] }}</td></tr>
            <tr><td>Queue connection</td><td>{{ $env['queue_conn'] }}</td></tr>
        </tbody></table>
    </section>
</div>

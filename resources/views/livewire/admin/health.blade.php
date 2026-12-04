<div>
    <h1>{{ __('System health') }}</h1>
    <p class="muted">{{ __('Every value below is measured from the live system when this page renders; nothing is cached or sampled.') }}</p>

    <div data-testid="health-checks">
    @foreach($checks as $name => $c)
        <section class="card" style="margin-bottom:12px">
            <h2 style="margin-top:0">{{ \App\Support\Labels::label('health', $name) }} <span class="badge" data-testid="health-{{ $name }}">{{ $c['ok'] ? __('OK') : __('attention') }}</span></h2>
            <p class="muted" style="margin:0">{{ $c['detail'] }}</p>
        </section>
    @endforeach
    </div>

    <section class="card" data-testid="health-env">
        <h2 style="margin-top:0">{{ __('Runtime') }}</h2>
        <table class="table"><tbody>
            <tr><td>{{ __('PHP') }}</td><td>{{ $env['php'] }}</td></tr>
            <tr><td>{{ __('Laravel') }}</td><td>{{ $env['laravel'] }}</td></tr>
            <tr><td>{{ __('Environment') }}</td><td>{{ $env['env'] }} {{ __('(debug') }} {{ $env['debug'] }})</td></tr>
            <tr><td>{{ __('Cache') }}</td><td>{{ $env['cache'] }}</td></tr>
            <tr><td>{{ __('Session') }}</td><td>{{ $env['session'] }}</td></tr>
            <tr><td>{{ __('Queue connection') }}</td><td>{{ $env['queue_conn'] }}</td></tr>
        </tbody></table>
    </section>
</div>

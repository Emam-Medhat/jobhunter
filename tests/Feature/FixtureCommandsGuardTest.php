<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

// Fixture writers must be unreachable from production and must fail loudly, not skip.
it('refuses e2e:seed in production and writes nothing', function () {
    $before = DB::table('users')->count();
    $this->app['env'] = 'production';

    expect(fn () => Artisan::call('e2e:seed', ['--real' => true]))
        ->toThrow(RuntimeException::class, 'refused when APP_ENV is production');

    $this->app['env'] = 'testing';
    expect(DB::table('users')->count())->toBe($before);
});

it('refuses e2e:new-job in production', function () {
    $before = DB::table('jobs')->count();
    $this->app['env'] = 'production';

    expect(fn () => Artisan::call('e2e:new-job'))->toThrow(RuntimeException::class, 'refused when APP_ENV is production');

    $this->app['env'] = 'testing';
    expect(DB::table('jobs')->count())->toBe($before);
});

it('hides fixture commands from the command list outside testing', function () {
    $cmd = Artisan::all()['e2e:seed'];
    expect($cmd->isHidden())->toBeFalse();
    $this->app['env'] = 'local';
    expect($cmd->isHidden())->toBeTrue();
    $this->app['env'] = 'testing';
});

it('does not ignore rows when copying real jobs', function () {
    $src = file_get_contents(app_path('Console/Commands/E2eSeed.php'));
    expect($src)->toContain('Real-job copy is partial')->and($src)->not->toContain("table('jobs')->insertOrIgnore");
});

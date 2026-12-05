<?php

namespace App\Http\Controllers;

use App\Services\Deploy\DataImport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;

/**
 * One-time installer for hosts with no command line. It exists only while SETUP_TOKEN is set in .env,
 * needs that token in the URL, runs once (a lock file stops a second run), and disappears when the token is removed.
 * It sits outside the web middleware group on purpose: with no APP_KEY yet there are no sessions or encrypted cookies to use.
 */
class SetupController
{
    public const LOCK = 'framework/setup.lock';

    public static function token(): string
    {
        return (string) ($_ENV['SETUP_TOKEN'] ?? $_SERVER['SETUP_TOKEN'] ?? getenv('SETUP_TOKEN') ?: '');
    }

    private function authorised(string $given): bool
    {
        $t = self::token();

        return $t !== '' && strlen($t) >= 24 && hash_equals($t, $given);
    }

    private function page(string $body, int $status = 200)
    {
        return response('<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><title>Setup</title><body style="font-family:system-ui;max-width:42rem;margin:2rem auto;padding:0 1rem"><h1>Global Job Hunter setup</h1>'.$body, $status)
            ->header('Cache-Control', 'no-store');
    }

    public function show(string $token)
    {
        abort_unless($this->authorised($token), 404);
        if (is_file(storage_path(self::LOCK))) {
            return $this->page('<p>Setup already ran. It will not run again. Remove <code>SETUP_TOKEN</code> from <code>.env</code> and delete the setup files (see FREE-HOST.md).</p>', 410);
        }

        $files = (new DataImport)->files(storage_path('app/data'));

        return $this->page('<p>This will, once: create the application key if missing, create the database tables, create the roles and the first admin from <code>SUPER_ADMIN_*</code> in <code>.env</code>, link storage, and cache the configuration.</p>'
            .($files === []
                ? '<p>No data files in <code>storage/app/data</code>, so the site starts empty. To load your jobs and companies, upload the data files there first (see FREE-HOST.md), then press the button.</p>'
                : '<p><b>'.count($files).' data file(s) found</b> in <code>storage/app/data</code> ('.e(implode(', ', array_keys($files))).'). They will be loaded after the tables are created, and every imported password will be replaced with a random one.</p>')
            .'<form method="post"><button type="submit" style="padding:.6rem 1rem">Run setup once</button></form>');
    }

    public function run(Request $request, string $token)
    {
        abort_unless($this->authorised($token), 404);
        if (is_file(storage_path(self::LOCK))) {
            return $this->page('<p>Setup already ran. It will not run again.</p>', 410);
        }
        if (app()->environment('testing') && ! config('app.setup_allow_in_tests')) {
            abort(404);
        }

        $log = [];
        $ok = true;
        $step = function (string $label, callable $fn) use (&$log, &$ok) {
            try {
                $out = trim((string) $fn());
                $log[] = ['ok', $label, $out];
            } catch (\Throwable $e) {
                $ok = false;
                $log[] = ['FAILED', $label, get_class($e).': '.mb_substr($e->getMessage(), 0, 300)];
            }
        };

        $step('Application key', function () {
            if (config('app.key')) { return 'already set'; }
            $env = base_path('.env');
            if (! is_file($env) || ! is_writable($env)) { throw new \RuntimeException('.env is missing or not writable, so the key cannot be saved.'); }
            $key = 'base64:'.base64_encode(random_bytes(32));
            $text = file_get_contents($env);
            $text = preg_match('/^APP_KEY=.*$/m', $text) ? preg_replace('/^APP_KEY=.*$/m', 'APP_KEY='.$key, $text) : $text."\nAPP_KEY=".$key."\n";
            file_put_contents($env, $text);
            config(['app.key' => $key]);

            return 'created and saved to .env (not shown)';
        });
        if ($ok) {
            $step('migrate', fn () => Artisan::call('migrate', ['--force' => true]) === 0 ? 'done' : Artisan::output());
            // Data comes after the schema and before the seeder, so the seeder can repair anything the dump does not carry
            // (roles, permissions, plans) and the super admin from .env is the only account with a usable password.
            $step('data import', function () {
                $dir = storage_path('app/data');
                if ((new DataImport)->files($dir) === []) {
                    return 'no data files, the site starts empty';
                }
                $r = app(DataImport::class)->run($dir);

                return $r['tables'].' table(s) from '.count($r['files']).' file(s); '
                    .$r['users'].' imported password(s) replaced with random values; '
                    .($r['super_admin'] ? 'super admin: '.$r['super_admin'] : 'no SUPER_ADMIN_* set');
            });
            $step('db:seed', fn () => Artisan::call('db:seed', ['--force' => true]) === 0 ? 'done' : Artisan::output());
            $step('storage:link', function () {
                if (file_exists(public_path('storage'))) { return 'already there'; }
                if (! function_exists('symlink')) { throw new \RuntimeException('symlink() is disabled on this host. Set PUBLIC_UPLOADS_PATH instead (see FREE-HOST.md).'); }
                Artisan::call('storage:link');

                return trim(Artisan::output());
            });
            // route:cache is skipped on purpose: it would keep this setup route alive after the token is removed.
            $step('config:cache', fn () => Artisan::call('config:cache') === 0 ? 'done' : Artisan::output());
            $step('view:cache', fn () => Artisan::call('view:cache') === 0 ? 'done' : Artisan::output());
            $step('event:cache', fn () => Artisan::call('event:cache') === 0 ? 'done' : Artisan::output());
        }
        if ($ok) {
            @mkdir(dirname(storage_path(self::LOCK)), 0775, true);
            file_put_contents(storage_path(self::LOCK), now()->toIso8601String());
        }

        $rows = collect($log)->map(fn ($r) => '<li><b>'.e($r[0]).'</b> '.e($r[1]).($r[2] !== '' ? ': <code>'.e($r[2]).'</code>' : '').'</li>')->implode('');

        return $this->page('<ul>'.$rows.'</ul>'.($ok
            ? '<p><b>Setup finished.</b> Now remove <code>SETUP_TOKEN</code>, <code>SUPER_ADMIN_EMAIL</code> and <code>SUPER_ADMIN_PASSWORD</code> from <code>.env</code>, delete <code>routes/setup.php</code> and <code>app/Http/Controllers/SetupController.php</code>, then sign in and change the password.</p>'
            : '<p><b>Setup stopped at the failed step.</b> Fix it and reload this page. Nothing after the failed step ran. The lock was not written, so you can run it again; migrate is safe to repeat.</p>'), $ok ? 200 : 500);
    }
}

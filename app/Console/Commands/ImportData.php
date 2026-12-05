<?php

namespace App\Console\Commands;

use App\Services\Deploy\DataImport;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

/**
 * Loads the site's data (jobs, companies, sources, taxonomies) into a database whose schema already exists.
 * Run `php artisan migrate --force` first: the schema comes from migrations, the data comes from here.
 * Hosts with no command line use the same code through the one-time installer (see FREE-HOST.md).
 */
class ImportData extends Command
{
    use ConfirmableTrait;

    protected $signature = 'data:import {path? : a .sql dump or a directory of numbered parts (default: storage/app/data)}
        {--force : run in production without asking}';

    protected $description = 'Empty the data tables and load a data-only dump into them, then lock down every imported password';

    public function handle(DataImport $import): int
    {
        if (! $this->confirmToProceed()) {
            return self::FAILURE;
        }
        $path = $this->argument('path') ?: storage_path('app/data');
        if (! file_exists($path)) {
            $this->error("Nothing at $path. Put the dump (or the numbered parts) there, or pass a path.");

            return self::FAILURE;
        }

        $files = is_dir($path) ? $import->files($path) : [basename($path) => $path];
        if ($files === []) {
            $this->error("No .sql files in $path.");

            return self::FAILURE;
        }
        $this->line('Importing '.count($files).' file(s) from '.$path.' into '.config('database.connections.'.config('database.default').'.database'));

        try {
            $r = $import->run($path);
        } catch (\Throwable $e) {
            $this->error('Import failed: '.get_class($e).': '.$e->getMessage());
            $this->line('The tables were emptied before the load, so this database is now partial. Fix the file and run it again: the import empties and reloads, it does not append.');

            return self::FAILURE;
        }

        foreach ($r['files'] as $f) {
            $this->line(sprintf('  %-22s %6.2f MB  %d statement(s)', $f['file'], $f['bytes'] / 1048576, $f['statements']));
        }
        $this->info($r['tables'].' table(s) loaded.');
        $this->line('Passwords replaced with random values: '.$r['users'].' user(s).');
        if ($r['super_admin']) {
            $this->line('Super admin from SUPER_ADMIN_*: '.$r['super_admin']);
        } else {
            $this->warn('SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD are not set, so no account can sign in yet.');
        }
        $this->line('Counts now: '.$this->counts());

        return self::SUCCESS;
    }

    private function counts(): string
    {
        $out = [];
        foreach (['jobs', 'companies', 'sources', 'languages', 'users'] as $t) {
            try {
                $out[] = $t.'='.\Illuminate\Support\Facades\DB::table($t)->count();
            } catch (\Throwable) {
                // table not in this schema; nothing to report
            }
        }

        return implode(' ', $out);
    }
}

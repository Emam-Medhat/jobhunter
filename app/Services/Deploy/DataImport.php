<?php

namespace App\Services\Deploy;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Loads a data-only dump into a database whose schema was already created by `php artisan migrate`.
 * Used by the `data:import` command and by the HTTP installer, so a host with no command line can do it.
 *
 * Why it empties the tables first: the schema comes from migrations, and a few migrations insert their own
 * catalogue rows (two sources, roles, plans). A data dump carries ids as they were on the machine it came
 * from, so importing on top of those rows either collides or, with INSERT IGNORE, silently drops the
 * colliding rows. Verified the hard way: two sources disappeared without an error. So: empty, then load.
 *
 * Password rule: every user that comes in with the data gets an unguessable random password. A public site
 * must never accept the test passwords that were used while building it. The one account that keeps a
 * usable password is the super admin created from SUPER_ADMIN_* in the environment.
 */
class DataImport
{
    /** Tables that belong to the running install, not to the data: never emptied, never imported. */
    public const KEEP = ['migrations'];

    /** @return array{files: array<int, array{file: string, statements: int, bytes: int}>, tables: int, users: int, super_admin: ?string} */
    public function run(string $path): array
    {
        $files = is_dir($path) ? $this->files($path) : [basename($path) => $path];
        if ($files === []) {
            throw new \RuntimeException('No data files found in '.$path.'. Put the dump (or the numbered parts) there first.');
        }

        $this->emptyTables();
        $report = [];
        $tables = [];
        foreach ($files as $name => $file) {
            $n = 0;
            $bytes = 0;
            foreach ($this->statements($file) as $sql) {
                DB::statement($sql);
                $n++;
                $bytes += strlen($sql);
                if (preg_match('/^INSERT(?:\s+IGNORE)?\s+INTO\s+`([A-Za-z0-9_]+)`/i', $sql, $m)) {
                    $tables[$m[1]] = true;
                }
            }
            $report[] = ['file' => $name, 'statements' => $n, 'bytes' => $bytes];
        }

        $users = $this->randomizePasswords();

        return [
            'files' => $report,
            'tables' => count($tables),
            'users' => $users,
            'super_admin' => $this->ensureSuperAdmin(),
        ];
    }

    /** @return array<string, string> name => absolute path, in the order they must be imported */
    public function files(string $dir): array
    {
        $out = [];
        foreach (glob(rtrim($dir, '/').'/*.sql') ?: [] as $f) {
            $out[basename($f)] = $f;
        }
        ksort($out, SORT_NATURAL);

        return $out;
    }

    /** Empties every table the data owns, with foreign keys off. `migrations` stays so the schema state is kept. */
    public function emptyTables(): int
    {
        $tables = $this->tables();
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        try {
            foreach ($tables as $t) {
                DB::statement('TRUNCATE TABLE `'.$t.'`');
            }
        } finally {
            DB::statement('SET FOREIGN_KEY_CHECKS=1');
        }

        return count($tables);
    }

    /** @return string[] every base table in the current database except the ones we keep */
    public function tables(): array
    {
        $rows = DB::select(
            'select table_name as t from information_schema.tables where table_schema = database() and table_type = ?',
            ['BASE TABLE']
        );

        return array_values(array_filter(
            array_map(fn ($r) => (string) $r->t, $rows),
            fn ($t) => ! in_array($t, self::KEEP, true)
        ));
    }

    /** Reads a data-only dump and yields one complete statement at a time. mysqldump puts one statement per line. */
    private function statements(string $file): \Generator
    {
        $handle = fopen($file, 'rb');
        if (! $handle) {
            throw new \RuntimeException('Cannot read '.$file);
        }
        try {
            while (($line = fgets($handle)) !== false) {
                $trim = ltrim($line);
                if ($trim === '' || str_starts_with($trim, '--') || str_starts_with($trim, '/*!') || str_starts_with($trim, '#')) {
                    continue;
                }
                if (! str_ends_with(rtrim($line), ';')) {
                    throw new \RuntimeException('Refusing to import '.basename($file).': a line does not end with ";" so a statement would be cut in half: '.mb_substr(trim($line), 0, 120));
                }
                if (preg_match('/^(SET|START TRANSACTION|COMMIT|LOCK TABLES|UNLOCK TABLES)\b/i', $trim)) {
                    continue; // we set these ourselves, and a dump's SET NAMES can carry a collation MariaDB does not have
                }
                yield rtrim($line);
            }
        } finally {
            fclose($handle);
        }
    }

    /** Replaces every stored password hash with a fresh random one. Returns how many rows changed. */
    public function randomizePasswords(): int
    {
        if (! $this->hasTable('users')) {
            return 0;
        }
        $n = 0;
        foreach (DB::table('users')->select('id')->orderBy('id')->pluck('id') as $id) {
            DB::table('users')->where('id', $id)->update([
                'password' => Hash::make(Str::random(48)),
                'remember_token' => null,
            ]);
            $n++;
        }

        return $n;
    }

    /** Creates or repairs the super admin from the environment and gives it the environment password. */
    public function ensureSuperAdmin(): ?string
    {
        $email = env('SUPER_ADMIN_EMAIL');
        $password = env('SUPER_ADMIN_PASSWORD');
        if (! $email || ! $password) {
            return null;
        }
        $now = now();
        $existing = DB::table('users')->where('email', $email)->first();
        if ($existing) {
            DB::table('users')->where('id', $existing->id)->update([
                'password' => Hash::make($password),
                'email_verified_at' => $existing->email_verified_at ?? $now,
                'updated_at' => $now,
            ]);
            $id = $existing->id;
        } else {
            $id = DB::table('users')->insertGetId([
                'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
                'email' => $email,
                'password' => Hash::make($password),
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        $roleId = DB::table('roles')->where('name', 'super_admin')->value('id');
        if ($roleId && $this->hasTable('model_has_roles')) {
            $has = DB::table('model_has_roles')->where('role_id', $roleId)->where('model_id', $id)->exists();
            if (! $has) {
                DB::table('model_has_roles')->insert([
                    'role_id' => $roleId, 'model_type' => 'App\\Models\\User', 'model_id' => $id,
                ]);
            }
        }

        return $email;
    }

    private function hasTable(string $table): bool
    {
        return in_array($table, array_map(
            fn ($r) => (string) $r->t,
            DB::select('select table_name as t from information_schema.tables where table_schema = database()')
        ), true);
    }
}

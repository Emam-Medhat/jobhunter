<?php

use App\Services\Deploy\DataImport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/*
 * The data import is the one step that decides what a public site contains, so it is tested with real SQL:
 * a real dump file, the real tables, the real password rewrite. No mocks.
 */
afterEach(function () {
    @unlink(storage_path('app/data/parts-test.sql'));
    @rmdir(storage_path('app/data'));
    unset($_ENV['SUPER_ADMIN_EMAIL'], $_ENV['SUPER_ADMIN_PASSWORD'], $_ENV['SUPER_ADMIN_NAME']);
});

function writeDataFile(string $sql): string
{
    $dir = storage_path('app/data');
    @mkdir($dir, 0775, true);
    $path = $dir.'/parts-test.sql';
    file_put_contents($path, $sql);

    return $path;
}

it('empties the tables, loads the dump, and refuses a statement that is cut in half', function () {
    DB::table('sources')->insert(['id' => 500, 'key' => 'stale', 'name' => 'Stale row that must disappear']);
    $path = writeDataFile(
        "-- a comment line, ignored\n".
        "INSERT INTO `sources` (`id`, `key`, `name`) VALUES (1,'remotive','Remotive'),(2,'remoteok','Remote OK');\n"
    );

    $r = (new DataImport)->run($path);

    expect($r['tables'])->toBe(1)
        ->and($r['files'][0]['statements'])->toBe(1)
        ->and(DB::table('sources')->count())->toBe(2)
        ->and(DB::table('sources')->where('key', 'stale')->exists())->toBeFalse();

    // a line without its semicolon means the file was cut in the middle of a statement: refuse, do not guess
    $bad = writeDataFile("INSERT INTO `sources` (`id`, `key`, `name`) VALUES (3,'half','Half a row')\n");
    expect(fn () => (new DataImport)->run($bad))->toThrow(RuntimeException::class, 'cut in half');
});

it('replaces every imported password and keeps only the super admin usable', function () {
    $path = writeDataFile(
        "INSERT INTO `users` (`id`, `name`, `email`, `password`, `created_at`, `updated_at`) VALUES ".
        "(1,'Nadia Khalil','nadia@test.example','".Hash::make('Password123!')."',NOW(),NOW()),".
        "(2,'Omar Hassan','omar@test.example','".Hash::make('Password123!')."',NOW(),NOW());\n"
    );
    $_ENV['SUPER_ADMIN_EMAIL'] = 'owner@test.example';
    $_ENV['SUPER_ADMIN_PASSWORD'] = 'A-strong-owner-password-2026';
    $_ENV['SUPER_ADMIN_NAME'] = 'Owner';

    $r = (new DataImport)->run($path);

    expect($r['users'])->toBe(2)
        ->and($r['super_admin'])->toBe('owner@test.example')
        ->and(DB::table('users')->count())->toBe(3);

    // the test accounts that shipped with the data can no longer authenticate with their old password
    foreach (['nadia@test.example', 'omar@test.example'] as $email) {
        $u = DB::table('users')->where('email', $email)->first();
        expect(Hash::check('Password123!', $u->password))->toBeFalse()
            ->and(strlen($u->password))->toBeGreaterThan(50)
            ->and($u->remember_token)->toBeNull();
    }

    // the owner account created at setup keeps the password from the environment, and can authenticate.
    // The seeder runs after the import in the real flow (it repairs roles, permissions and plans), so mirror that here.
    $this->seed();   // DatabaseSeeder: roles, plans, sources, and the super admin from SUPER_ADMIN_*
    $owner = DB::table('users')->where('email', 'owner@test.example')->first();
    expect(Hash::check('A-strong-owner-password-2026', $owner->password))->toBeTrue()
        ->and(DB::table('model_has_roles')->where('model_id', $owner->id)->exists())->toBeTrue()
        ->and(DB::table('roles')->where('id', DB::table('model_has_roles')->where('model_id', $owner->id)->value('role_id'))->value('name'))->toBe('super_admin');
});

it('keeps the migrations table, so the schema state survives an import', function () {
    $before = DB::table('migrations')->count();
    expect($before)->toBeGreaterThan(0);
    $path = writeDataFile("INSERT INTO `sources` (`id`, `key`, `name`) VALUES (1,'remotive','Remotive');\n");

    (new DataImport)->run($path);

    expect(DB::table('migrations')->count())->toBe($before);
});

<?php

namespace App\Console\Commands;

use App\Models\Source;
use App\Models\User;
use App\Services\Sources\Adapters\RemoteOkAdapter;
use App\Services\Sources\Adapters\RemotiveAdapter;
use App\Services\Sources\SourceRunner;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Fixture data for browser tests. Refuses to run anywhere except the isolated test database. */
class E2eSeed extends Command
{
    protected $signature = 'e2e:seed';
    protected $description = 'Reset the TEST database and load fixture jobs for browser E2E tests (never touches jobhunter)';

    public function handle(): int
    {
        if (app()->environment() !== 'testing' || DB::connection()->getDatabaseName() !== 'jobhunter_test') {
            $this->error('Refused: only runs with APP_ENV=testing on jobhunter_test.');

            return self::FAILURE;
        }
        Artisan::call('migrate:fresh', ['--force' => true]);
        app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
        $this->call('db:seed', ['--class' => \Database\Seeders\SourceSeeder::class, '--force' => true]);
        $u = User::factory()->create(['email' => 'e2e-candidate@example.test', 'password' => bcrypt('E2e-fixture-pass-1')]);
        $u->assignRole('candidate');
        $u->profile()->create([]);
        \App\Models\CandidateProfile::factory()->create(['user_id' => $u->id]);

        $a = User::factory()->create(['email' => 'e2e-admin@example.test', 'password' => bcrypt('E2e-fixture-pass-1')]);
        $a->assignRole('super_admin');
        $a->profile()->create([]);

        Http::fake([
            'remotive.com/*' => Http::response(['jobs' => [
                ['id' => 5, 'url' => 'https://remotive.com/remote-jobs/e2e-5', 'title' => 'Fixture PHP Developer', 'company_name' => 'Fixture Co', 'candidate_required_location' => 'Worldwide', 'publication_date' => '2026-11-30T10:00:00', 'salary' => '', 'description' => 'fixture'],
                ['id' => 6, 'url' => 'https://remotive.com/remote-jobs/e2e-6', 'title' => 'Fixture Designer', 'company_name' => 'Other Fixture', 'candidate_required_location' => 'Europe', 'publication_date' => '2026-11-30T11:00:00', 'salary' => '', 'description' => 'fixture'],
            ]]),
            'remoteok.com/*' => Http::response([['legal' => 'x'], ['id' => '9', 'url' => 'https://remoteok.com/remote-jobs/e2e-9', 'position' => 'Fixture PHP Developer', 'company' => 'Fixture Co', 'location' => 'Worldwide', 'epoch' => 1796037642, 'description' => 'fixture']]),
        ]);
        foreach (['remotive' => new RemotiveAdapter(), 'remoteok' => new RemoteOkAdapter()] as $k => $a) {
            $s = Source::where('key', $k)->first();
            $s->forceFill(['status' => 'working'])->save();
            app(SourceRunner::class)->run($s, $a, true);
        }
        $this->info('E2E fixtures ready (fake HTTP, test DB).');

        return self::SUCCESS;
    }
}

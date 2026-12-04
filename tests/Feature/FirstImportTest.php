<?php

use App\Livewire\Admin\Sources as AdminSources;
use App\Livewire\Candidate\Jobs as JobsPage;
use App\Models\Job;
use App\Models\Source;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function fakeKeylessProviders(array $boards = ['jobs' => []]): void
{
    Http::fake([
        'remoteok.com/api*' => Http::response([
            ['legal' => 'See https://remoteok.com/api'],
            ['id' => 9001, 'position' => 'PHP Engineer', 'company' => 'Acme Remote', 'location' => 'Worldwide',
                'url' => 'https://remoteok.com/remote-jobs/9001', 'description' => 'Build the thing',
                'epoch' => 1796000000, 'salary_min' => 50000, 'salary_max' => 70000, 'tags' => ['php']],
        ]),
        'remotive.com/api/remote-jobs*' => Http::response(['jobs' => [[
            'id' => 9101, 'title' => 'Laravel Developer', 'company_name' => 'Remotive Co',
            'candidate_required_location' => 'Worldwide', 'url' => 'https://remotive.com/remote-jobs/9101',
            'description' => '<p>Laravel</p>', 'publication_date' => '2026-12-01T09:00:00',
            'salary' => '$60,000 - $80,000', 'job_type' => 'full_time',
        ]]]),
        'jobicy.com/api/jobs*' => Http::response(['success' => true, 'hasMore' => false, 'nextCursor' => null, 'jobs' => [[
            'id' => 9201, 'url' => 'https://jobicy.com/jobs/9201-x', 'jobTitle' => 'Jobicy Engineer', 'companyName' => 'Jobicy Co', 'jobType' => ['Full-Time'], 'jobGeo' => 'Anywhere',
            'jobDescription' => '<p>Go</p>', 'pubDate' => '2026-12-04T05:38:50+00:00']]]),
        'himalayas.app/jobs/api*' => Http::response(['nextCursor' => null, 'jobs' => [[
            'title' => 'Himalayas Engineer', 'companyName' => 'Him Co', 'employmentType' => 'Full Time', 'locationRestrictions' => [], 'description' => '<p>Rust</p>', 'pubDate' => 1796367006,
            'expiryDate' => time() + 86400 * 10, 'applicationLink' => 'https://himalayas.app/companies/him/jobs/x', 'guid' => 'https://himalayas.app/companies/him/jobs/x']]]),
        'boards-api.greenhouse.io/*' => Http::response($boards),
        'api.lever.co/*' => Http::response([]),
    ]);
}

it('seeds the source rows and plan catalogue on a fresh install, with every source disabled', function () {
    $this->seed();

    expect(Source::count())->toBe(11)
        ->and(Source::where('enabled', true)->count())->toBe(0)
        ->and(DB::table('plans')->count())->toBe(3);
});

it('loads real jobs from the keyless sources with one command', function () {
    $this->seed();
    fakeKeylessProviders();

    $this->artisan('jobs:first-import', ['--boards' => 0])->assertExitCode(0);

    expect(Job::count())->toBe(4)
        ->and(Job::where('title', 'Jobicy Engineer')->exists())->toBeTrue()->and(Job::where('title', 'Himalayas Engineer')->exists())->toBeTrue()
        ->and(Job::where('title', 'PHP Engineer')->exists())->toBeTrue()
        ->and(Job::where('title', 'Laravel Developer')->exists())->toBeTrue();

    $remoteok = Source::where('key', 'remoteok')->first();
    expect($remoteok->status)->toBe('working')
        ->and($remoteok->last_success_at)->not->toBeNull()
        ->and(DB::table('source_scan_logs')->where('outcome', 'success')->count())->toBe(4);
});

it('calls no provider on a dry run and writes nothing', function () {
    $this->seed();
    Http::preventStrayRequests();

    $this->artisan('jobs:first-import', ['--dry-run' => true])->assertExitCode(0);

    expect(Job::count())->toBe(0);
    Http::assertNothingSent();
});

it('does not duplicate jobs when the first import runs twice', function () {
    $this->seed();
    fakeKeylessProviders();

    $this->artisan('jobs:first-import', ['--boards' => 0])->assertExitCode(0);
    $first = Job::count();
    $this->artisan('jobs:first-import', ['--boards' => 0])->assertExitCode(0);

    expect($first)->toBe(4)->and(Job::count())->toBe(4);
});

it('syncs an approved board and marks the board source working only after rows land', function () {
    $this->seed();
    fakeKeylessProviders(['jobs' => [[
        'id' => 5001, 'title' => 'Backend Engineer', 'company_name' => 'Careem',
        'absolute_url' => 'https://boards.greenhouse.io/careem/jobs/5001',
        'location' => ['name' => 'Dubai, UAE'], 'updated_at' => '2026-11-30T10:00:00Z',
        'content' => '<p>Hi</p>', 'departments' => [['name' => 'Eng']],
    ]]]);

    expect(Source::where('key', 'greenhouse')->first()->status)->not->toBe('working');

    $this->artisan('jobs:first-import', ['--boards' => 1, '--gap' => 0])->assertExitCode(0);

    expect(Job::where('title', 'Backend Engineer')->exists())->toBeTrue()
        ->and(Source::where('key', 'greenhouse')->first()->status)->toBe('working');
});

it('shows staff the exact import command when the catalogue is empty', function () {
    $admin = makeUser('super_admin');

    Livewire::actingAs($admin)->test(JobsPage::class)
        ->assertSee('No jobs in the catalogue yet')
        ->assertSee('php artisan jobs:first-import')
        ->assertDontSee('No active jobs match.');
});

it('tells a candidate that an administrator has to import, without operator commands', function () {
    $user = makeUser();

    Livewire::actingAs($user)->test(JobsPage::class)
        ->assertSee('No jobs in the catalogue yet')
        ->assertSee('An administrator still has to run the first import')
        ->assertDontSee('php artisan jobs:first-import');
});

it('keeps the ordinary empty result when the catalogue has jobs but the filter matches none', function () {
    DB::table('jobs')->insert([
        'title' => 'Data Analyst', 'normalized_title' => 'data analyst', 'company_name' => 'Some Co',
        'application_url' => 'https://example.com/job/1', 'fingerprint' => str_repeat('a', 64),
        'first_discovered_at' => now(), 'last_seen_at' => now(), 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $user = makeUser();

    Livewire::actingAs($user)->test(JobsPage::class)->set('q', 'zzz-no-such-title')
        ->assertSee('No active jobs match.')
        ->assertDontSee('No jobs in the catalogue yet');
});

it('shows the first-import hint on the admin sources page until something is fetched', function () {
    $this->seed();
    $admin = makeUser('super_admin');

    Livewire::actingAs($admin)->test(AdminSources::class)
        ->assertSee('php artisan jobs:first-import');
});

<?php

use App\Livewire\Candidate\Jobs as JobsPage;
use App\Models\Company;
use App\Models\Job;
use App\Models\Source;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function seedJob(string $title = 'Backend Engineer', string $company = 'Acme'): Job
{
    $id = DB::table('jobs')->insertGetId([
        'title' => $title, 'normalized_title' => strtolower($title), 'company_name' => $company,
        'application_url' => 'https://example.com/job/'.md5($title), 'fingerprint' => hash('sha256', $title.$company),
        'first_discovered_at' => now(), 'last_seen_at' => now(), 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return Job::find($id);
}

it('shows stat cards from real counts only', function () {
    seedJob('Backend Engineer');
    seedJob('Data Analyst');
    Company::create(['name' => 'Acme', 'normalized_name' => 'acme']);
    $user = makeUser();

    Livewire::actingAs($user)->test(JobsPage::class)
        ->assertSeeHtml('data-testid="stat-jobs"')
        ->assertSee('2')
        ->assertSeeHtml('data-testid="stat-companies"')
        ->assertDontSeeHtml('data-testid="stat-users"');
});

it('hides every stat card when there is no real data', function () {
    $user = makeUser();

    Livewire::actingAs($user)->test(JobsPage::class)
        ->assertDontSeeHtml('data-testid="stat-jobs"')
        ->assertDontSeeHtml('data-testid="stat-companies"')
        ->assertSee('No jobs in the catalogue yet');
});

it('gives staff the real import button and refuses it to candidates', function () {
    $this->seed();
    Http::fake([
        'remoteok.com/api*' => Http::response([['id' => 1, 'position' => 'PHP Engineer', 'company' => 'Acme Remote', 'location' => 'Worldwide', 'url' => 'https://remoteok.com/remote-jobs/1', 'description' => 'Build', 'epoch' => 1796000000]]),
        'remotive.com/api/remote-jobs*' => Http::response(['jobs' => []]),
        'jobicy.com/*' => Http::response(['jobs' => []]),
        'himalayas.app/*' => Http::response(['jobs' => [], 'nextCursor' => null]),
    ]);
    $admin = makeUser('super_admin');
    $candidate = makeUser();

    Livewire::actingAs($candidate)->test(JobsPage::class)->call('runFirstImport')->assertStatus(403);

    Livewire::actingAs($admin)->test(JobsPage::class)
        ->assertSeeHtml('data-testid="run-import"')
        ->call('runFirstImport')
        ->assertSee('Imported 1 real job from')
        ->assertSet('importMessage', fn ($m) => str_contains($m, 'Remote OK'));

    expect(Job::count())->toBe(1)
        ->and(Source::where('key', 'remoteok')->first()->status)->toBe('working');
});

it('does not run the import again once the catalogue has jobs', function () {
    seedJob('Backend Engineer');
    $admin = makeUser('super_admin');

    Livewire::actingAs($admin)->test(JobsPage::class)->call('runFirstImport')
        ->assertSet('importMessage', fn ($m) => str_contains($m, 'already has jobs'));
});

it('renders the hero, the quick search and the Ctrl+K hint', function () {
    $user = makeUser();

    Livewire::actingAs($user)->test(JobsPage::class)
        ->assertSeeHtml('data-testid="jobs-hero"')
        ->assertSeeHtml('id="jobs-quick-search"')
        ->assertSee('Ctrl + K');
});

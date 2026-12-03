<?php

use App\Models\Company;
use App\Models\CompanyWatch;
use App\Models\Job;
use App\Notifications\CompanyWatchAlert;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Support\Facades\DB;

// Phase N: company watchlists + new-job alerts. Real MySQL (jobhunter_test).

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toEndWith('_test');
});

function mkCompany(string $name = 'Watch Co'): Company
{
    return Company::create(['name' => $name, 'normalized_name' => mb_strtolower($name)]);
}

function mkCompanyJob(Company $c, array $o = []): Job
{
    return Job::create(array_merge([
        'title' => 'Watchable Role', 'normalized_title' => 'watchable role', 'company_id' => $c->id,
        'company_name' => $c->name, 'status' => 'active', 'description' => 'x', 'location' => 'Cairo, Egypt',
        'country' => 'Egypt', 'published_at' => now(), 'application_url' => 'https://x.test/'.bin2hex(random_bytes(4)),
        'fingerprint' => bin2hex(random_bytes(32)), 'first_discovered_at' => now(), 'last_seen_at' => now(),
    ], $o));
}

it('toggles a watch from the company page, once per user-company pair', function () {
    $u = makeUser('candidate');
    $c = mkCompany();
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\CompanyDetail::class, ['company' => $c])
        ->call('toggleWatch')->assertSet('message', __('Watching. You will get a daily alert when this company posts new jobs.'));
    expect(CompanyWatch::where('user_id', $u->id)->where('company_id', $c->id)->exists())->toBeTrue();
    // second click removes it
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\CompanyDetail::class, ['company' => $c])
        ->call('toggleWatch')->assertSet('message', __('Removed from your watched companies.'));
    expect(CompanyWatch::count())->toBe(0);
});

it('the Watching directory tab lists only companies the user watches', function () {
    $u = makeUser('candidate'); $other = makeUser('candidate');
    $mine = mkCompany('Mine Co'); $theirs = mkCompany('Theirs Co'); $nobodys = mkCompany('Nobodys Co');
    CompanyWatch::create(['user_id' => $u->id, 'company_id' => $mine->id]);
    CompanyWatch::create(['user_id' => $other->id, 'company_id' => $theirs->id]);
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Companies::class)
        ->set('view', 'watching')->assertSee('Mine Co')->assertDontSee('Theirs Co')->assertDontSee('Nobodys Co');
});

it('alerts on new jobs at watched companies only, grouped per user, with watermark dedupe', function () {
    Notification::fake();
    $u = makeUser('candidate');
    $watched = mkCompany('Watched Co'); $unwatched = mkCompany('Unwatched Co');
    $w = CompanyWatch::create(['user_id' => $u->id, 'company_id' => $watched->id]);
    $w->forceFill(['created_at' => now()->subHour()])->save();
    mkCompanyJob($watched, ['title' => 'Fresh Watch Role']);
    mkCompanyJob($unwatched, ['title' => 'Other Role']);
    mkCompanyJob($watched, ['title' => 'Expired Role', 'status' => 'expired']);   // inactive: never alerted

    expect(NotificationCenter::sendCompanyWatchAlerts())->toBe(1);
    Notification::assertSentTo($u, CompanyWatchAlert::class, fn ($n) => count($n->jobs) === 1 && $n->jobs[0]['title'] === 'Fresh Watch Role' && $n->jobs[0]['company'] === 'Watched Co');
    expect($w->fresh()->last_sent_at)->not->toBeNull();
    expect(NotificationCenter::sendCompanyWatchAlerts())->toBe(0);   // nothing new since the watermark
});

it('skips inactive users', function () {
    Notification::fake();
    $u = makeUser('candidate');
    $c = mkCompany();
    CompanyWatch::create(['user_id' => $u->id, 'company_id' => $c->id]);
    mkCompanyJob($c);
    $u->forceFill(['status' => 'suspended'])->save();
    expect(NotificationCenter::sendCompanyWatchAlerts())->toBe(0);
});

it('renders the watch alert on the notifications page', function () {
    $u = makeUser('candidate');
    $u->notify(new CompanyWatchAlert([['company' => 'Watched Co', 'title' => 'Fresh Watch Role', 'url' => 'https://x.test/j1']]));
    $html = $this->actingAs($u)->get('/notifications')->assertOk()->getContent();
    expect($html)->toContain('new jobs at companies you watch')->toContain('Fresh Watch Role')->toContain('view=watching');
});

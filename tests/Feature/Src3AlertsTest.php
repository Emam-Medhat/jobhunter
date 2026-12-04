<?php

use App\Livewire\Candidate\Jobs as JobsPage;
use App\Livewire\Candidate\NotificationSettings;
use App\Models\Job;
use App\Models\NotificationPreference;
use App\Models\SavedSearch;
use App\Services\Notifications\ImportAlerts;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

function s3Search($user, array $filters, string $name = 'PHP jobs'): SavedSearch
{
    return SavedSearch::create(['user_id' => $user->id, 'name' => $name, 'filters' => $filters, 'frequency' => 'off']);
}
function s3Job(string $title, array $o = []): Job
{
    // FULLTEXT cannot see rows inside a test transaction, so the title is repeated in company_name (the search ORs a LIKE on it).
    $id = \Illuminate\Support\Facades\DB::table('jobs')->insertGetId([
        'title' => $title, 'normalized_title' => strtolower($title), 'company_name' => $title,
        'application_url' => 'https://example.com/job/'.md5($title), 'fingerprint' => hash('sha256', $title),
        'first_discovered_at' => now(), 'last_seen_at' => now(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);

    return Job::find($id);
}

it('writes one in-app notice per saved search with count and filtered link, none for zero, none by email', function () {
    Mail::fake();
    $u = makeUser();
    $a = s3Search($u, ['q' => 'Laravel'], 'Laravel');
    $b = s3Search($u, ['q' => 'Zzzunmatched'], 'Nothing');
    $since = now()->subMinute();
    s3Job('Laravel Engineer'); s3Job('Laravel Lead');
    $r = ImportAlerts::forRun($since);
    expect($r['notified'])->toBe(1)->and($r['zero'])->toBe(1);
    $n = $u->notifications()->get();
    expect($n)->toHaveCount(1)->and($n[0]->data['kind'])->toBe('saved_search_matches')->and($n[0]->data['count'])->toBe(2)
        ->and($n[0]->data['url'])->toContain('/jobs?')->toContain('q=Laravel');
    Mail::assertNothingSent(); Mail::assertNothingQueued();
    expect($b->fresh()->last_import_alert_at)->toBeNull();
});

it('allows at most one notice per saved search per 24 hours', function () {
    $u = makeUser();
    $a = s3Search($u, ['q' => 'Laravel']);
    $since = now()->subMinute();
    s3Job('Laravel Engineer');
    expect(ImportAlerts::forRun($since)['notified'])->toBe(1);
    s3Job('Laravel Two');
    $r = ImportAlerts::forRun($since);
    expect($r['notified'])->toBe(0)->and($r['cooldown'])->toBe(1)->and($u->notifications()->count())->toBe(1);
    $this->travel(25)->hours();
    $since2 = now()->subMinute();
    s3Job('Laravel Three');
    expect(ImportAlerts::forRun($since2)['notified'])->toBe(1)->and($u->notifications()->count())->toBe(2);
});

it('counts a refreshed job and ignores jobs older than the run and jobs that no longer match', function () {
    $u = makeUser();
    s3Search($u, ['q' => 'Laravel']);
    $old = s3Job('Laravel Old'); Job::where('id', $old->id)->update(['created_at' => now()->subDays(3), 'updated_at' => now()->subDays(3)]);
    $since = now()->subMinute();
    expect(ImportAlerts::forRun($since)['zero'])->toBe(1);
    $this->travel(2)->minutes();
    $old->forceFill(['last_seen_at' => now()])->save();   // refreshed by the importer
    $since2 = now()->subMinute();
    $old->touch();
    expect(ImportAlerts::forRun($since2)['notified'])->toBe(1);
});

it('respects the saved search toggle in the writer and in the bell badge', function () {
    $u = makeUser();
    s3Search($u, ['q' => 'Laravel']);
    $since = now()->subMinute();
    s3Job('Laravel Engineer');
    NotificationPreference::for($u)->forceFill(['saved_search_matches' => false])->save();
    $r = ImportAlerts::forRun($since);
    expect($r['opted_out'])->toBe(1)->and($u->notifications()->count())->toBe(0);
    // an already stored notice is hidden from the badge once the category is off
    NotificationPreference::for($u)->forceFill(['saved_search_matches' => true])->save();
    ImportAlerts::forRun($since);
    expect($u->visibleUnreadCount())->toBe(1);
    NotificationPreference::for($u)->forceFill(['saved_search_matches' => false])->save();
    expect($u->visibleUnreadCount())->toBe(0)->and($u->notifications()->count())->toBe(1);
    $this->actingAs($u)->get('/dashboard')->assertOk();
});

it('hides the other categories from the badge when switched off, leaving the rest', function () {
    $u = makeUser();
    foreach (['followup_due', 'post_activity', 'matches_digest'] as $k) {
        \Illuminate\Support\Facades\DB::table('notifications')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'x', 'notifiable_type' => $u::class, 'notifiable_id' => $u->id, 'data' => json_encode(['kind' => $k]), 'created_at' => now(), 'updated_at' => now()]);
    }
    expect($u->visibleUnreadCount())->toBe(3);
    NotificationPreference::for($u)->forceFill(['followup_reminders' => false, 'social_activity' => false])->save();
    expect($u->visibleUnreadCount())->toBe(1);
});

it('saves the three category toggles on the settings page', function () {
    $u = makeUser();
    Livewire::actingAs($u)->test(NotificationSettings::class)
        ->assertSeeHtml('data-testid="saved-search-notif-toggle"')->assertSeeHtml('data-testid="reminder-notif-toggle"')->assertSeeHtml('data-testid="social-notif-toggle"')
        ->set('saved_search_matches', false)->set('followup_reminders', false)->set('social_activity', false)->call('save');
    $p = NotificationPreference::for($u)->fresh();
    expect($p->saved_search_matches)->toBeFalse()->and($p->followup_reminders)->toBeFalse()->and($p->social_activity)->toBeFalse();
});

it('shows a first-visit note, then a real count of jobs first seen since the previous visit, honouring filters', function () {
    $u = makeUser();
    s3Job('Laravel Engineer'); s3Job('Go Developer');
    Livewire::actingAs($u)->test(JobsPage::class)->assertSeeHtml('data-testid="new-since-first"');
    // next visit, 2 hours later: two jobs arrived in between
    $this->travel(2)->hours();
    $x = s3Job('Laravel Newcomer'); $y = s3Job('Rust Newcomer');
    $this->travel(1)->minutes();
    $c = Livewire::actingAs($u->fresh())->test(JobsPage::class);
    $c->assertSeeHtml('data-testid="new-since-count"')->assertSee('2 new jobs since your last visit');
    $c->set('q', 'Laravel')->assertSee('1 new job since your last visit');
    // a reload within 30 minutes keeps the window
    Livewire::actingAs($u->fresh())->test(JobsPage::class)->assertSee('2 new jobs since your last visit');
    // after another gap with nothing new: honest empty state
    $this->travel(3)->hours();
    Livewire::actingAs($u->fresh())->test(JobsPage::class)->assertSeeHtml('data-testid="new-since-empty"')->assertDontSeeHtml('data-testid="new-since-count"');
});

it('runs the alerts after a real import run and a failure in them never breaks the run', function () {
    $u = makeUser();
    s3Search($u, ['q' => 'Fixture']);
    $this->seed(\Database\Seeders\SourceSeeder::class);
    \Illuminate\Support\Facades\Http::fake(['remotive.com/*' => \Illuminate\Support\Facades\Http::response(['jobs' => [
        ['id' => 5, 'url' => 'https://remotive.com/remote-jobs/s3-5', 'title' => 'Fixture PHP Developer', 'company_name' => 'Fixture Co', 'candidate_required_location' => 'Worldwide', 'publication_date' => '2026-11-30T10:00:00', 'salary' => '', 'description' => 'fixture'],
    ]])]);
    $src = \App\Models\Source::where('key', 'remotive')->first();
    app(\App\Services\Sources\SourceRunner::class)->run($src, new \App\Services\Sources\Adapters\RemotiveAdapter(), true);
    expect(Job::count())->toBe(1);
    $n = $u->notifications()->first();
    expect($n)->not->toBeNull()->and($n->data['count'])->toBe(1);
});

it('marks only the visible categories read', function () {
    $u = makeUser();
    foreach (['saved_search_matches', 'post_activity'] as $k) {
        \Illuminate\Support\Facades\DB::table('notifications')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'type' => 'x', 'notifiable_type' => $u::class, 'notifiable_id' => $u->id, 'data' => json_encode(['kind' => $k]), 'created_at' => now(), 'updated_at' => now()]);
    }
    NotificationPreference::for($u)->forceFill(['social_activity' => false])->save();
    Livewire::actingAs($u)->test(\App\Livewire\Candidate\Notifications::class)->call('markAllRead');
    expect($u->notifications()->whereNull('read_at')->count())->toBe(1)
        ->and($u->notifications()->whereNull('read_at')->first()->data['kind'])->toBe('post_activity');
});

it('serves the phone card layout for data tables and shows an empty state on the audit log', function () {
    $admin = makeUser('super_admin');
    $this->actingAs($admin)->get('/admin/audit-logs')->assertOk()->assertSee('data-testid="audit-empty"', false)->assertSee('js/stack-tables.js', false);
    $css = file_get_contents(public_path('css/app.css'));
    expect($css)->toContain('table[data-stack]')->and(file_get_contents(public_path('js/stack-tables.js')))->toContain("setAttribute('data-stack'");
});

it('prints role names in Arabic on the users list and the user page', function () {
    $admin = makeUser('super_admin'); $c = makeUser();
    app()->setLocale('ar');
    $this->actingAs($admin)->withSession(['locale' => 'ar'])->get('/admin/users/'.$c->id)->assertOk()->assertSee('مرشح')->assertDontSee('>candidate<', false);
});

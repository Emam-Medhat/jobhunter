<?php

use App\Livewire\Candidate\Notifications;
use App\Livewire\Candidate\NotificationSettings;
use App\Models\Application;
use App\Models\Job;
use App\Models\JobMatch;
use App\Models\NotificationPreference;
use App\Notifications\FollowUpDue;
use App\Notifications\MatchesDigest;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

function eJob(int $n, string $status = 'active'): Job
{
    return Job::create(['title' => "E Job $n", 'normalized_title' => "e job $n", 'company_name' => "ECo$n", 'location' => 'Cairo', 'country' => 'Egypt', 'workplace_type' => 'onsite', 'application_url' => "https://e.test/e$n", 'description' => '<p>x</p>', 'fingerprint' => hash('sha256', "ej$n"), 'status' => $status, 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now()]);
}

function eMatch($u, Job $j, int $score, $at): JobMatch
{
    return JobMatch::create(['user_id' => $u->id, 'job_id' => $j->id, 'score' => $score, 'components' => [], 'matching_skills' => [], 'missing_skills' => [], 'strengths' => [], 'weaknesses' => [], 'explanation' => 'x', 'input_hash' => hash('sha256', $u->id.$j->id), 'computed_at' => $at]);
}

it('creates default preferences on first use', function () {
    $p = NotificationPreference::for(makeUser('candidate'));
    expect($p->matches_digest)->toBe('daily')->and($p->followup_reminders)->toBeTrue()
        ->and($p->channel_database)->toBeTrue()->and($p->channel_email)->toBeTrue();
});

it('daily digest: sends new matches only, skips when none, remembers the last send, respects off', function () {
    Notification::fake();
    $u = makeUser('candidate');
    $old = eMatch($u, eJob(1), 90, now()->subDays(3));
    expect(NotificationCenter::sendDigests('daily'))->toBe(0); // nothing new yet
    Notification::assertNothingSent();
    $this->travel(2)->seconds();   // cursor and computed_at are second-precision columns
    $new = eMatch($u, eJob(2), 95, now());
    $expired = eMatch($u, eJob(3, 'expired'), 99, now());
    expect(NotificationCenter::sendDigests('daily'))->toBe(1);
    Notification::assertSentTo($u, MatchesDigest::class, fn ($n) => count($n->matches) === 1 && $n->matches[0]['title'] === 'E Job 2' && in_array('database', $n->via($u), true) && in_array('mail', $n->via($u), true));
    expect(NotificationCenter::sendDigests('daily'))->toBe(0); // already sent
    $u2 = makeUser('candidate');
    NotificationPreference::for($u2)->forceFill(['matches_digest' => 'off'])->save();
    eMatch($u2, eJob(4), 90, now());
    expect(NotificationCenter::sendDigests('daily'))->toBe(0);
    Notification::assertNotSentTo($u2, MatchesDigest::class);
});

it('channel preferences decide the channels', function () {
    $u = makeUser('candidate');
    NotificationPreference::for($u)->forceFill(['channel_email' => false])->save();
    expect((new MatchesDigest([], 'daily'))->via($u))->toBe(['database']);
    NotificationPreference::for($u)->forceFill(['channel_email' => true, 'channel_database' => false])->save();
    expect((new MatchesDigest([], 'daily'))->via($u))->toBe(['mail']);
});

it('follow-up reminders: due items only, terminal stages and archived excluded, grouped per user', function () {
    Notification::fake();
    $u = makeUser('candidate');
    $mk = fn (string $stage, $due, array $o = []) => Application::create(array_merge(['user_id' => $u->id, 'title' => "R $stage", 'company_name' => 'Co', 'stage' => $stage, 'next_action' => 'Call', 'next_action_at' => $due], $o));
    $mk('interview', now()->subDay()->toDateString());
    $mk('applied', now()->toDateString());
    $mk('hired', now()->subDay()->toDateString());
    $mk('screening', now()->addDays(2)->toDateString());
    $mk('offer', now()->subDay()->toDateString(), ['archived_at' => now()]);
    expect(NotificationCenter::sendFollowUps())->toBe(1);
    Notification::assertSentTo($u, FollowUpDue::class, fn ($n) => count($n->items) === 2 && $n->items[0]['due'] <= now()->toDateString());
    // a user who turns reminders off gets nothing
    $u2 = makeUser('candidate');
    NotificationPreference::for($u2)->forceFill(['followup_reminders' => false])->save();
    Application::create(['user_id' => $u2->id, 'title' => 'X', 'company_name' => 'Co', 'stage' => 'interview', 'next_action_at' => now()->subDay()->toDateString()]);
    expect(NotificationCenter::sendFollowUps())->toBe(1); // only the first user again
    Notification::assertNotSentTo($u2, FollowUpDue::class);
});

it('renders the digest mail with the real matches through the mail template', function () {
    $u = makeUser('candidate');
    $n = new MatchesDigest([['title' => 'Backend Dev', 'company' => 'Acme', 'score' => 88, 'url' => 'https://x.test/1']], 'daily');
    $html = (string) $n->toMail($u)->render();
    expect($html)->toContain('Backend Dev')->and($html)->toContain('Acme')->and($html)->toContain('88%');
    expect($n->toMail($u)->subject)->toContain('daily');
});

it('settings page saves preferences and shows the mail test-mode note', function () {
    $u = makeUser('candidate');
    Livewire::actingAs($u)->test(NotificationSettings::class)
        ->assertSee('test mode')
        ->set('matches_digest', 'weekly')->set('followup_reminders', false)->set('channel_email', false)
        ->call('save')->assertSee('Saved.');
    $p = NotificationPreference::for($u);
    expect($p->matches_digest)->toBe('weekly')->and($p->followup_reminders)->toBeFalse()->and($p->channel_email)->toBeFalse();
});

it('notifications page lists only my own and marks all read', function () {
    $a = makeUser('candidate'); $b = makeUser('candidate');
    $a->notify(new FollowUpDue([['title' => 'Mine', 'company' => 'Co', 'next_action' => 'Call', 'due' => '2026-12-01']]));
    $b->notify(new FollowUpDue([['title' => 'Not yours', 'company' => 'Co', 'next_action' => 'Call', 'due' => '2026-12-01']]));
    Livewire::actingAs($a)->test(Notifications::class)->assertSee('Mine')->assertDontSee('Not yours');
    expect($a->unreadNotifications()->count())->toBe(1);
    Livewire::actingAs($a)->test(Notifications::class)->call('markAllRead');
    expect($a->unreadNotifications()->count())->toBe(0);
});

it('command runs all kinds; guests are redirected from the notification pages', function () {
    Notification::fake();
    $u = makeUser('candidate');
    eMatch($u, eJob(9), 80, now());
    $this->artisan('notifications:send', ['--kind' => 'all'])->assertSuccessful();
    Notification::assertSentTo($u, MatchesDigest::class);
    $this->get('/notifications')->assertRedirect('/login');
    $this->get('/settings/notifications')->assertRedirect('/login');
});

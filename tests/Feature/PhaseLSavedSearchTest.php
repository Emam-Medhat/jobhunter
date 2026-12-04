<?php

use App\Models\Job;
use App\Models\SavedSearch;
use App\Models\User;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Support\Facades\DB;

// Phase L: saved searches with job alerts. Real MySQL (jobhunter_test).

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toEndWith('_test');
});

function makeJobRow(array $attrs = []): Job
{
    return Job::create(array_merge([
        'title' => 'Zq Laravel Role', 'normalized_title' => 'zq laravel role',
        'company_name' => 'Alert Co', 'status' => 'active', 'description' => 'x',
        'location' => 'Cairo, Egypt', 'country' => 'Egypt', 'city' => 'Cairo', 'published_at' => now(),
        'application_url' => 'https://x.test/'.bin2hex(random_bytes(4)),
        'fingerprint' => bin2hex(random_bytes(32)),
        'first_discovered_at' => now(), 'last_seen_at' => now(),
    ], $attrs));
}

it('saves the current filters from the Jobs page and validates input', function () {
    $u = makeUser('candidate');
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Jobs::class)
        ->set('q', 'php')->set('country', 'Egypt')->set('remote', true)
        ->set('saveName', 'PHP Egypt remote')->set('saveFrequency', 'daily')->call('saveSearch')
        ->assertSet('saveMessage', __('Search saved. Alerts only list jobs that arrive after the previous alert.'));
    $s = SavedSearch::sole();
    expect($s->user_id)->toBe($u->id)->and($s->frequency)->toBe('daily')
        ->and($s->filters['q'])->toBe('php')->and($s->filters['country'])->toBe('Egypt')->and((bool) $s->filters['remote'])->toBeTrue();

    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Jobs::class)
        ->set('saveName', 'ab')->call('saveSearch')->assertHasErrors('saveName');
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Jobs::class)
        ->set('saveName', 'ok name')->set('saveFrequency', 'hourly')->call('saveSearch')->assertHasErrors('saveFrequency');
});

it('caps saved searches per user', function () {
    $u = makeUser('candidate');
    foreach (range(1, SavedSearch::PER_USER_LIMIT) as $i) {
        SavedSearch::create(['user_id' => $u->id, 'name' => 's'.$i, 'filters' => [], 'frequency' => 'off']);
    }
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Jobs::class)
        ->set('saveName', 'one too many')->call('saveSearch')
        ->assertSet('saveMessage', trans_choice('You have reached the limit of :count saved search.|You have reached the limit of :count saved searches.', SavedSearch::PER_USER_LIMIT, ['count' => SavedSearch::PER_USER_LIMIT]));
    expect(SavedSearch::count())->toBe(SavedSearch::PER_USER_LIMIT);
});

it('lists only the owner\'s searches and refuses to touch other users\' rows', function () {
    $a = makeUser('candidate'); $b = makeUser('candidate');
    $mine = SavedSearch::create(['user_id' => $a->id, 'name' => 'mine', 'filters' => [], 'frequency' => 'daily']);
    $theirs = SavedSearch::create(['user_id' => $b->id, 'name' => 'theirs', 'filters' => [], 'frequency' => 'daily']);

    Livewire\Livewire::actingAs($a)->test(\App\Livewire\Candidate\SavedSearches::class)
        ->assertSee('mine')->assertDontSee('theirs');
    Livewire\Livewire::actingAs($a)->test(\App\Livewire\Candidate\SavedSearches::class)->call('setFrequency', $theirs->id, 'off')->assertNotFound();
    Livewire\Livewire::actingAs($a)->test(\App\Livewire\Candidate\SavedSearches::class)->call('delete', $theirs->id)->assertNotFound();
    expect(SavedSearch::find($theirs->id)->frequency)->toBe('daily');   // untouched

    Livewire\Livewire::actingAs($a)->test(\App\Livewire\Candidate\SavedSearches::class)->call('setFrequency', $mine->id, 'weekly');
    expect($mine->fresh()->frequency)->toBe('weekly');
    Livewire\Livewire::actingAs($a)->test(\App\Livewire\Candidate\SavedSearches::class)->call('delete', $mine->id);
    expect(SavedSearch::find($mine->id))->toBeNull();
});

it('alerts on new matching jobs only, advances the watermark, and honors frequency', function () {
    Notification::fake();   // intercepts the send; the database row assertion lives in the rendering test below
    $u = makeUser('candidate');
    $search = SavedSearch::create(['user_id' => $u->id, 'name' => 'laravel', 'filters' => ['q' => 'Zq'], 'frequency' => 'daily']);
    $search->forceFill(['created_at' => now()->subHour()])->save();   // backdate: the alert window starts at search creation

    makeJobRow();   // created now: inside the alert window
    makeJobRow(['title' => 'Unrelated Role', 'normalized_title' => 'unrelated role']);

    expect(NotificationCenter::sendSavedSearchAlerts('daily'))->toBe(1);
    Notification::assertSentTo($u, \App\Notifications\SavedSearchAlert::class, fn ($n) => count($n->jobs) === 1 && $n->jobs[0]['title'] === 'Zq Laravel Role');
    expect($search->fresh()->last_sent_at)->not->toBeNull();

    // nothing new since the watermark: no second alert
    expect(NotificationCenter::sendSavedSearchAlerts('daily'))->toBe(0);
    // weekly kind does not pick up a daily search; off never sends
    expect(NotificationCenter::sendSavedSearchAlerts('weekly'))->toBe(0);
    $search->forceFill(['frequency' => 'off', 'last_sent_at' => now()->subDay()])->save();
    makeJobRow();
    expect(NotificationCenter::sendSavedSearchAlerts('daily'))->toBe(0);
});

it('skips inactive users', function () {
    Notification::fake();
    $u = makeUser('candidate');
    $search = SavedSearch::create(['user_id' => $u->id, 'name' => 'x', 'filters' => [], 'frequency' => 'daily']);
    $search->forceFill(['created_at' => now()->subHour()])->save();
    makeJobRow();
    $u->forceFill(['status' => 'suspended'])->save();
    expect(NotificationCenter::sendSavedSearchAlerts('daily'))->toBe(0);
});

it('renders a saved_search_alert on the notifications page with a link back to the filtered Jobs page', function () {
    $u = makeUser('candidate');
    $search = SavedSearch::create(['user_id' => $u->id, 'name' => 'Egypt roles', 'filters' => ['country' => 'Egypt'], 'frequency' => 'daily']);
    $search->forceFill(['created_at' => now()->subHour()])->save();
    makeJobRow(['country' => 'Egypt']);
    expect(NotificationCenter::sendSavedSearchAlerts('daily'))->toBe(1);

    $html = $this->actingAs($u)->get('/notifications')->assertOk()->getContent();
    expect($html)->toContain('Egypt roles')->toContain('Zq Laravel Role')->toContain(urlencode('country').'=Egypt');
});

it('builds a filters-carrying /jobs URL and a human summary', function () {
    $s = new SavedSearch(['filters' => ['q' => 'php', 'country' => 'Egypt', 'remote' => true, 'sort' => 'newest']]);
    expect($s->url())->toContain('/jobs?')->toContain('q=php')->toContain('country=Egypt')->toContain('remote=1')->not->toContain('sort=');
    expect($s->summary())->toContain('php')->toContain('Egypt')->toContain('Remote only');
});

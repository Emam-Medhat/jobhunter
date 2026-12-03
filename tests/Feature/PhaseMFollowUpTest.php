<?php

use App\Models\Application;
use App\Notifications\FollowUpDue;
use App\Services\Applications\ApplicationTracker;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Support\Facades\DB;

// Phase M: follow-up reminders extended (suggest, snooze, stale nudges). Real MySQL (jobhunter_test).

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toEndWith('_test');
});

function mkApp(array $o = []): Application
{
    return Application::create(array_merge(['user_id' => makeUser('candidate')->id, 'title' => 'Role', 'company_name' => 'Co', 'stage' => 'applied'], $o));
}

it('suggests a stage-based next step and nothing for terminal or wishlist stages', function () {
    expect(ApplicationTracker::suggest('applied')['next_action_at'])->toBe(now()->addDays(7)->toDateString());
    expect(ApplicationTracker::suggest('screening')['next_action_at'])->toBe(now()->addDays(5)->toDateString());
    expect(ApplicationTracker::suggest('interview')['next_action_at'])->toBe(now()->addDays(2)->toDateString());
    expect(ApplicationTracker::suggest('offer')['next_action_at'])->toBe(now()->addDays(3)->toDateString());
    foreach (['wishlist', 'hired', 'rejected', 'withdrawn'] as $s) { expect(ApplicationTracker::suggest($s))->toBeNull(); }
});

it('fills the editor from the suggest button but saves only when the user saves', function () {
    $u = makeUser('candidate');
    $a = Application::create(['user_id' => $u->id, 'title' => 'R', 'company_name' => 'C', 'stage' => 'interview']);
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Applications::class)
        ->call('open', $a->id)->call('suggestFollowUp')
        ->assertSet('next_action', 'Send a thank-you note and follow up')
        ->assertSet('next_action_at', now()->addDays(2)->toDateString());
    expect($a->fresh()->next_action_at)->toBeNull();   // not saved until the user saves
});

it('snoozes only the owner\'s application a week out and keeps the action text', function () {
    $u = makeUser('candidate'); $other = makeUser('candidate');
    $a = Application::create(['user_id' => $u->id, 'title' => 'R', 'company_name' => 'C', 'stage' => 'applied', 'next_action' => 'Call HR', 'next_action_at' => now()->toDateString()]);
    Livewire\Livewire::actingAs($other)->test(\App\Livewire\Candidate\Applications::class)->call('snooze', $a->id)->assertNotFound();
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Applications::class)->call('snooze', $a->id);
    expect($a->fresh()->next_action_at->toDateString())->toBe(now()->addDays(7)->toDateString())
        ->and($a->fresh()->next_action)->toBe('Call HR');
    // default text when none was set
    $b = Application::create(['user_id' => $u->id, 'title' => 'R2', 'company_name' => 'C', 'stage' => 'applied', 'next_action_at' => now()->toDateString()]);
    ApplicationTracker::snooze($b);
    expect($b->fresh()->next_action)->toBe('Follow up');
});

it('adds stale applications (active stage, no next step, untouched 7+ days) to the follow-up reminder', function () {
    Notification::fake();
    $u = makeUser('candidate');
    $stale = Application::create(['user_id' => $u->id, 'title' => 'Stale Role', 'company_name' => 'Old Co', 'stage' => 'interview']);
    $stale->timestamps = false; $stale->forceFill(['updated_at' => now()->subDays(9)])->save(); $stale->timestamps = true;
    Application::create(['user_id' => $u->id, 'title' => 'Fresh Role', 'company_name' => 'New Co', 'stage' => 'interview']);  // recent: not stale
    Application::create(['user_id' => $u->id, 'title' => 'Wished', 'company_name' => 'Co', 'stage' => 'wishlist']);        // wishlist: never stale

    expect(NotificationCenter::sendFollowUps())->toBe(1);
    Notification::assertSentTo($u, FollowUpDue::class, fn ($n) => count($n->stale) === 1 && $n->stale[0]['title'] === 'Stale Role' && $n->items === []);
});

it('renders the stale section on the notifications page', function () {
    $u = makeUser('candidate');
    $u->notify(new FollowUpDue([], [['title' => 'Stale Role', 'company' => 'Old Co', 'stage' => 'Interview', 'days' => 9]]));
    $html = $this->actingAs($u)->get('/notifications')->assertOk()->getContent();
    expect($html)->toContain('Waiting with no follow-up scheduled')->toContain('Stale Role');
});

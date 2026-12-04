<?php

use App\Livewire\Candidate\Applications;
use App\Livewire\Candidate\JobDetail;
use App\Models\Application;
use App\Models\Job;
use App\Services\Applications\ApplicationTracker as T;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

function cJob(array $o = []): Job
{
    static $n = 0; $n++;

    return Job::create(array_merge(['title' => "C Job $n", 'normalized_title' => "c job $n", 'company_name' => 'CoC', 'location' => 'Cairo', 'country' => 'Egypt', 'workplace_type' => 'onsite', 'application_url' => 'https://e.test/c'.$n,
        'description' => '<p>x</p>', 'fingerprint' => hash('sha256', "cj$n"), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now()], $o));
}

it('tracks a job once per user, copies title/company/link, and logs the history', function () {
    $u = makeUser('candidate'); $j = cJob();
    $a = T::fromJob($u, $j);
    expect($a->stage)->toBe('wishlist')->and($a->title)->toBe($j->title)->and($a->url)->toBe('https://e.test/c'.(int) filter_var($j->title, FILTER_SANITIZE_NUMBER_INT));
    expect(T::fromJob($u, $j)->id)->toBe($a->id)->and(Application::count())->toBe(1);
    T::move($a, 'applied', 'sent from the company site'); T::move($a, 'interview');
    $a->refresh();
    expect($a->stage)->toBe('interview')->and($a->applied_at->toDateString())->toBe(now()->toDateString())
        ->and(DB::table('application_events')->where('application_id', $a->id)->orderBy('id')->pluck('type')->all())->toBe(['created', 'stage_changed', 'stage_changed']);
    expect(fn () => T::move($a, 'teleported'))->toThrow(ValidationException::class);
    expect(Application::STAGES)->toHaveKeys(['wishlist', 'applied', 'screening', 'interview', 'offer', 'hired', 'rejected', 'withdrawn']);
});

it('keeps the job and deletes nothing when a posting is removed; a script link is never stored', function () {
    $u = makeUser('candidate'); $j = cJob(['application_url' => 'javascript:alert(1)']);
    $a = T::fromJob($u, $j);
    expect($a->url)->toBeNull()->and(T::safeUrl('https://ok.test/x'))->toBe('https://ok.test/x')->and(T::safeUrl('data:text/html,x'))->toBeNull();
    $j->forceDelete();
    expect($a->fresh()->job_id)->toBeNull()->and($a->fresh()->title)->toBe($j->title);
});

it('kanban page: add manually, move between stages, save notes and a due date, show due follow-ups, archive and restore', function () {
    $u = makeUser('candidate');
    $c = Livewire::actingAs($u)->test(Applications::class)->set('title', 'Backend Dev')->set('company_name', 'Acme')->set('url', 'https://acme.test/job')->call('add')->assertSee('Added "Backend Dev"');
    $a = Application::first();
    $c->call('move', $a->id, 'screening')->assertSee('Reviewing');   // the stage label the user asked for
    expect($a->fresh()->stage)->toBe('screening');
    $c->call('open', $a->id)->set('notes', 'Call on Monday')->set('next_action', 'Send thanks')->set('next_action_at', now()->subDay()->toDateString())->call('saveDetails')->assertSee('1 follow-up due');
    expect($a->fresh()->notes)->toBe('Call on Monday')->and($a->fresh()->next_action_at->toDateString())->toBe(now()->subDay()->toDateString());
    $c->call('archive', $a->id)->assertDontSee('Backend Dev');
    expect($a->fresh()->archived_at)->not->toBeNull();
    $c->set('showArchived', true)->assertSee('Backend Dev')->call('archive', $a->id, false);
    expect($a->fresh()->archived_at)->toBeNull();
    $c->set('title', '')->set('company_name', '')->call('add')->assertHasErrors(['title', 'company_name']);
});

it('users only see and change their own applications', function () {
    $a = makeUser('candidate'); $b = makeUser('candidate');
    $mine = T::manual($a, ['title' => 'Secret Role', 'company_name' => 'Hidden Inc']);
    Livewire::actingAs($b)->test(Applications::class)->assertDontSee('Secret Role');
    Livewire::actingAs($b)->test(Applications::class)->call('move', $mine->id, 'offer')->assertStatus(404);
    Livewire::actingAs($b)->test(Applications::class)->call('open', $mine->id)->assertStatus(404);
    expect($mine->fresh()->stage)->toBe('wishlist');
});

it('job page: track button and "mark as applied" feed the tracker; nothing is submitted anywhere', function () {
    \Illuminate\Support\Facades\Http::fake();
    $u = makeUser('candidate'); $j = cJob();
    $c = Livewire::actingAs($u)->test(JobDetail::class, ['job' => $j])->call('track')->assertSee('In your applications as Saved');
    expect(Application::where('user_id', $u->id)->count())->toBe(1);
    $c->call('toggle', 'applied');
    expect(Application::where('user_id', $u->id)->first()->stage)->toBe('applied');
    \Illuminate\Support\Facades\Http::assertNothingSent();
});

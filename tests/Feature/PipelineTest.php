<?php

use App\Livewire\Candidate\Applications;
use App\Models\Application;
use App\Models\ApplicationInterview;
use App\Models\Cv;
use App\Services\Applications\ApplicationTracker;
use Livewire\Livewire;

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toBe('jobhunter_test');
});

function pipelineApp($user): Application
{
    return Application::create(['user_id' => $user->id, 'title' => 'Pipeline Role', 'company_name' => 'Pipeline Co', 'stage' => 'saved']);
}

it('uses the user\'s stage names in the order he asked for', function () {
    expect(array_values(Application::STAGES))->toBe(['Saved', 'Applied', 'Reviewing', 'Interview', 'Offer', 'Hired', 'Rejected', 'Withdrawn']);
});

it('records an interview with its details and lists it on the application', function () {
    $user = makeUser('candidate');
    $app = pipelineApp($user);

    Livewire::actingAs($user)->test(Applications::class)
        ->call('open', $app->id)
        ->set('interview_at', '2026-12-10T14:30')
        ->set('interview_kind', 'video')
        ->set('interview_where', 'https://meet.example/abc')
        ->set('interview_interviewer', 'Hiring Manager')
        ->set('interview_notes', 'Prepare system design examples')
        ->call('addInterview')
        ->assertSet('message', 'Interview recorded.')
        ->assertSee('Hiring Manager')
        ->assertSee('Prepare system design examples');

    $i = ApplicationInterview::firstOrFail();
    expect((int) $i->application_id)->toBe((int) $app->id);
    expect($i->kind)->toBe('video');
    expect($i->outcome)->toBe('pending');
    expect($i->scheduled_at->format('Y-m-d H:i'))->toBe('2026-12-10 14:30');

    // the stage history records it too
    expect(DB::table('application_events')->where('application_id', $app->id)->where('type', 'interview_added')->count())->toBe(1);
});

it('refuses an interview without a date or with an unknown type', function () {
    $user = makeUser('candidate');
    $app = pipelineApp($user);

    Livewire::actingAs($user)->test(Applications::class)
        ->call('open', $app->id)
        ->set('interview_at', '')
        ->call('addInterview')
        ->assertHasErrors(['interview']);

    Livewire::actingAs($user)->test(Applications::class)
        ->call('open', $app->id)
        ->set('interview_at', '2026-12-10T14:30')
        ->set('interview_kind', 'telepathy')
        ->call('addInterview')
        ->assertHasErrors(['interview']);

    expect(ApplicationInterview::count())->toBe(0);
});

it('removes an interview the user recorded', function () {
    $user = makeUser('candidate');
    $app = pipelineApp($user);
    $i = ApplicationTracker::addInterview($app, ['scheduled_at' => '2026-12-11 10:00', 'kind' => 'phone']);

    Livewire::actingAs($user)->test(Applications::class)
        ->call('open', $app->id)
        ->call('deleteInterview', $i->id)
        ->assertSet('message', 'Interview removed.');

    expect(ApplicationInterview::count())->toBe(0);
});

it('keeps one user out of another user\'s interviews', function () {
    $owner = makeUser('candidate');
    $other = makeUser('candidate');
    $app = pipelineApp($owner);
    $i = ApplicationTracker::addInterview($app, ['scheduled_at' => '2026-12-11 10:00', 'kind' => 'onsite']);

    Livewire::actingAs($other)->test(Applications::class)
        ->call('open', $app->id)
        ->assertStatus(404);

    expect(ApplicationInterview::count())->toBe(1);
});

it('saves which CV version went with the application', function () {
    $user = makeUser('candidate');
    $app = pipelineApp($user);
    $cv = Cv::create(['user_id' => $user->id, 'version' => 2, 'label' => 'Backend CV', 'original_name' => 'b.pdf', 'storage_path' => 'x', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => str_repeat('f', 64), 'is_default' => true]);

    Livewire::actingAs($user)->test(Applications::class)
        ->call('open', $app->id)
        ->set('cvId', $cv->id)
        ->call('saveDetails')
        ->assertSet('message', 'Saved.');

    expect((int) $app->fresh()->cv_id)->toBe((int) $cv->id);
});

it('says plainly that it never submits anything', function () {
    $user = makeUser('candidate');
    $app = pipelineApp($user);

    Livewire::actingAs($user)->test(Applications::class)
        ->call('open', $app->id)
        ->assertSee('It never submits an application to an employer for you.');
});

it('moves through the pipeline and records each stage change', function () {
    $user = makeUser('candidate');
    $app = pipelineApp($user);

    foreach (['applied', 'screening', 'interview', 'offer', 'hired'] as $stage) {
        ApplicationTracker::move($app->fresh(), $stage);
    }

    expect($app->fresh()->stage)->toBe('hired');
    expect(DB::table('application_events')->where('application_id', $app->id)->where('type', 'stage_changed')->count())->toBe(5);
    expect($app->fresh()->applied_at)->not->toBeNull();
});

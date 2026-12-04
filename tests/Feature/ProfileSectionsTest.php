<?php

use App\Livewire\Candidate\ProfileForm;
use App\Models\CandidateProfile;
use App\Models\User;
use Livewire\Livewire;

/** Phase PF1: publications, awards and volunteer experience. */

function pf1profile(User $user): CandidateProfile
{
    $p = $user->candidateProfile;
    $p->update(['full_name' => $user->name, 'email' => 'pf1-'.$user->id.'@example.test', 'headline' => 'Backend developer']);

    return $p->fresh();
}

function pf1form(): array
{
    return [
        'full_name' => 'Omar Hassan', 'email' => 'omar@example.test', 'headline' => 'Backend developer',
    ];
}

it('saves publications, awards and volunteer experience from the profile editor', function () {
    $user = makeUser();
    $p = pf1profile($user);

    Livewire::actingAs($user)->test(ProfileForm::class)
        ->set('form', pf1form())
        ->call('addPublication')->set('publications.0.title', 'Indexing strategies for MySQL')
            ->set('publications.0.publisher', 'Nile Tech Review')->set('publications.0.url', 'https://example.test/article')
            ->set('publications.0.published_on', '2025-04-10')
        ->call('addAward')->set('awards.0.title', 'Engineer of the year')->set('awards.0.issuer', 'Nile Robotics')
            ->set('awards.0.awarded_on', '2024-12-01')
        ->call('addVolunteer')->set('volunteer.0.organisation', 'Resala')->set('volunteer.0.role', 'Mentor')
            ->set('volunteer.0.started_on', '2023-01-15')->set('volunteer.0.ended_on', '2023-09-15')
        ->call('save')->assertHasNoErrors()->assertSet('saved', true);

    $p = $p->fresh()->load(['publications', 'awards', 'volunteerExperiences']);
    expect($p->publications)->toHaveCount(1)
        ->and($p->publications->first()->title)->toBe('Indexing strategies for MySQL')
        ->and($p->publications->first()->published_on->format('Y-m-d'))->toBe('2025-04-10')
        ->and($p->awards->first()->issuer)->toBe('Nile Robotics')
        ->and($p->volunteerExperiences->first()->organisation)->toBe('Resala')
        ->and($p->volunteerExperiences->first()->ended_on->format('Y-m-d'))->toBe('2023-09-15');
});

it('reloads the saved sections into the editor and replaces them on the next save', function () {
    $user = makeUser();
    $p = pf1profile($user);
    $p->publications()->create(['title' => 'First paper']);
    $p->awards()->create(['title' => 'First award']);
    $p->volunteerExperiences()->create(['organisation' => 'First org']);

    Livewire::actingAs($user)->test(ProfileForm::class)
        ->assertSet('publications.0.title', 'First paper')
        ->assertSet('awards.0.title', 'First award')
        ->assertSet('volunteer.0.organisation', 'First org')
        ->set('form', pf1form())
        ->call('removePublication', 0)
        ->call('addPublication')->set('publications.0.title', 'Second paper')
        ->call('save')->assertHasNoErrors();

    $p = $p->fresh()->load(['publications', 'awards', 'volunteerExperiences']);
    expect($p->publications->pluck('title')->all())->toBe(['Second paper'])
        ->and($p->awards)->toHaveCount(1)
        ->and($p->volunteerExperiences)->toHaveCount(1);
});

it('validates the new sections', function () {
    Livewire::actingAs(makeUser())->test(ProfileForm::class)
        ->set('form', pf1form())
        ->call('addPublication')->set('publications.0.title', '')
            ->set('publications.0.url', 'javascript:alert(1)')
        ->call('addAward')->set('awards.0.title', '')
        ->call('addVolunteer')->set('volunteer.0.organisation', '')
            ->set('volunteer.0.started_on', '2024-01-01')->set('volunteer.0.ended_on', '2023-01-01')
        ->call('save')->assertHasErrors([
            'publications.0.title', 'publications.0.url', 'awards.0.title',
            'volunteer.0.organisation', 'volunteer.0.ended_on',
        ]);
});

it('shows the new sections on the public profile when it is public', function () {
    $user = makeUser();
    $p = pf1profile($user);
    $p->publications()->create(['title' => 'Public paper', 'publisher' => 'Nile Tech Review']);
    $p->awards()->create(['title' => 'Public award', 'issuer' => 'Nile Robotics']);
    $p->volunteerExperiences()->create(['organisation' => 'Resala', 'role' => 'Mentor']);
    $user->forceFill(['profile_public' => true, 'profile_slug' => 'pf1-public'])->save();

    $this->get('/p/pf1-public')
        ->assertOk()
        ->assertSee('Public paper')->assertSee('Nile Tech Review')
        ->assertSee('Public award')->assertSee('Nile Robotics')
        ->assertSee('Resala')->assertSee('Mentor');
});

it('never shows the new sections on a private profile', function () {
    $user = makeUser();
    $p = pf1profile($user);
    $p->publications()->create(['title' => 'Secret paper']);
    $p->awards()->create(['title' => 'Secret award']);
    $p->volunteerExperiences()->create(['organisation' => 'Secret org']);
    $user->forceFill(['profile_public' => false, 'profile_slug' => 'pf1-private'])->save();

    $this->get('/p/pf1-private')->assertNotFound();
});

it('does not let optional sections inflate the completion percentage', function () {
    $user = makeUser();
    $p = pf1profile($user);
    $before = $p->calculateCompletion();

    $p->publications()->create(['title' => 'A paper']);
    $p->awards()->create(['title' => 'An award']);
    $p->volunteerExperiences()->create(['organisation' => 'An org']);

    expect($p->fresh()->calculateCompletion())->toBe($before);
});

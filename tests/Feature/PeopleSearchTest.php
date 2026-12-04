<?php

use App\Livewire\Social\PeopleSearch;
use App\Models\CandidateProfile;
use App\Models\Skill;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Phase SRCH1: people search over public profiles. */

function srchPerson(string $name, array $over = [], bool $public = true, string $slug = null): User
{
    $user = makeUser();
    $user->candidateProfile->update(array_merge([
        'full_name' => $name, 'email' => strtolower(str_replace(' ', '.', $name)).'@example.test',
        'headline' => 'Backend developer', 'current_city' => 'Mansoura', 'current_country' => 'Egypt',
    ], $over));
    $user->forceFill(['profile_public' => $public, 'profile_slug' => $slug ?? strtolower(str_replace(' ', '-', $name)).'-'.uniqid()])->save();

    return $user->fresh();
}

it('finds people by name, company, skill and location', function () {
    $omar = srchPerson('Omar Hassan');
    $omar->candidateProfile->experiences()->create(['title' => 'Backend Developer', 'company' => 'Nile Robotics', 'is_current' => true]);
    $omar->candidateProfile->skills()->sync([Skill::findOrCreateByName('Laravel')->id]);

    $sara = srchPerson('Sara Adel', ['current_city' => 'Berlin', 'current_country' => 'Germany']);
    $sara->candidateProfile->experiences()->create(['title' => 'Designer', 'company' => 'Delta Soft', 'is_current' => true]);

    $viewer = makeUser();

    Livewire::actingAs($viewer)->test(PeopleSearch::class)->set('name', 'Omar')
        ->assertSee('Omar Hassan')->assertDontSee('Sara Adel');

    Livewire::actingAs($viewer)->test(PeopleSearch::class)->set('company', 'Nile Robotics')
        ->assertSee('Omar Hassan')->assertDontSee('Sara Adel');

    Livewire::actingAs($viewer)->test(PeopleSearch::class)->set('skill', 'Laravel')
        ->assertSee('Omar Hassan')->assertDontSee('Sara Adel');

    Livewire::actingAs($viewer)->test(PeopleSearch::class)->set('location', 'Berlin')
        ->assertSee('Sara Adel')->assertDontSee('Omar Hassan');

    Livewire::actingAs($viewer)->test(PeopleSearch::class)->set('location', 'Egypt')
        ->assertSee('Omar Hassan')->assertDontSee('Sara Adel');
});

it('never lists a private profile', function () {
    srchPerson('Hidden Person', [], false, 'hidden-person');
    $viewer = makeUser();

    Livewire::actingAs($viewer)->test(PeopleSearch::class)->set('name', 'Hidden')
        ->assertDontSee('Hidden Person')
        ->assertSee('No public profiles match');
});

it('hides blocked people from search in both directions', function () {
    $a = srchPerson('Blocked One');
    $b = srchPerson('Blocked Two');
    $viewer = srchPerson('Viewer Person');
    UserBlock::create(['blocker_id' => $viewer->id, 'blocked_id' => $a->id]);
    UserBlock::create(['blocker_id' => $b->id, 'blocked_id' => $viewer->id]);

    Livewire::actingAs($viewer)->test(PeopleSearch::class)->set('name', 'Blocked')
        ->assertDontSee('Blocked One')->assertDontSee('Blocked Two');
});

it('shows an honest prompt before searching and an honest empty state after', function () {
    $viewer = makeUser();

    Livewire::actingAs($viewer)->test(PeopleSearch::class)
        ->assertSee('Type a name, a company, a skill or a location to search.');

    Livewire::actingAs($viewer)->test(PeopleSearch::class)->set('name', 'Nobodyatall')
        ->assertSee('No public profiles match these filters.')
        ->assertSee('0 people found');
});

it('requires a signed-in user', function () {
    $this->get('/people')->assertRedirect('/login');
});

it('has the indexes the search relies on', function () {
    // MySQL exposes these columns in upper case, so ask for them under our own names.
    $keys = collect(DB::select(
        'select TABLE_NAME as t, INDEX_NAME as i from information_schema.statistics where TABLE_SCHEMA = ?',
        [DB::getDatabaseName()]
    ))->map(fn ($r) => $r->t.'.'.$r->i)->all();

    expect($keys)->toContain('candidate_profiles.candidate_profiles_full_name_index')
        ->and($keys)->toContain('candidate_profiles.candidate_profiles_current_city_index')
        ->and($keys)->toContain('users.users_profile_public_index')
        ->and($keys)->toContain('candidate_experiences.candidate_experiences_company_index')
        ->and($keys)->toContain('skills.skills_name_unique');
});

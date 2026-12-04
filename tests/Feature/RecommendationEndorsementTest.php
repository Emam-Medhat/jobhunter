<?php

use App\Livewire\Candidate\ProfileForm;
use App\Models\CandidateProfile;
use App\Models\ProfileRecommendation;
use App\Models\Skill;
use App\Models\SkillEndorsement;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Phase PF2: recommendations written by other people, and skill endorsements. */

function pf2Candidate(string $slug, bool $public = true): User
{
    $user = makeUser();
    $user->candidateProfile->update(['full_name' => $user->name, 'email' => 'pf2-'.$user->id.'@example.test']);
    $user->forceFill(['profile_public' => $public, 'profile_slug' => $slug])->save();

    return $user->fresh();
}

function pf2Other(): User
{
    return makeUser();
}

it('lets another user write a recommendation that stays pending and private', function () {
    $owner = pf2Candidate('rec-owner');
    $author = pf2Other();

    $this->actingAs($author)->post('/p/rec-owner/recommend', [
        'relationship' => 'Worked together at Nile Robotics',
        'body' => 'Omar shipped the billing rewrite on time and documented all of it.',
    ])->assertRedirect()->assertSessionHas('ok');

    $rec = ProfileRecommendation::where('candidate_profile_id', $owner->candidateProfile->id)->first();
    expect($rec)->not->toBeNull()
        ->and($rec->status)->toBe(ProfileRecommendation::PENDING)
        ->and($rec->author_id)->toBe($author->id)
        ->and(DB::table('notifications')->where('notifiable_id', $owner->id)->where('data', 'like', '%profile_recommendation%')->count())->toBe(1);

    // Pending is never public.
    $this->get('/p/rec-owner')->assertOk()->assertDontSee('Omar shipped the billing rewrite');
});

it('shows a recommendation publicly only after the owner accepts it, and hides it again on hide', function () {
    $owner = pf2Candidate('rec-accept');
    $author = pf2Other();
    $rec = ProfileRecommendation::create([
        'candidate_profile_id' => $owner->candidateProfile->id, 'author_id' => $author->id,
        'relationship' => 'Managed them', 'body' => 'Careful with details and fast to review pull requests.', 'status' => 'pending',
    ]);

    Livewire::actingAs($owner)->test(ProfileForm::class)
        ->call('acceptRecommendation', $rec->id)->assertSet('saved', true);
    expect($rec->fresh()->status)->toBe('accepted');

    $this->get('/p/rec-accept')->assertOk()
        ->assertSee('Careful with details and fast to review pull requests.')
        ->assertSee($author->name);

    Livewire::actingAs($owner)->test(ProfileForm::class)->call('hideRecommendation', $rec->id);
    expect($rec->fresh()->status)->toBe('hidden');
    $this->get('/p/rec-accept')->assertOk()->assertDontSee('Careful with details and fast to review pull requests.');
});

it('refuses recommendations on your own profile, on private profiles and duplicates', function () {
    $owner = pf2Candidate('rec-guard');
    $author = pf2Other();

    $this->actingAs($owner)->post('/p/rec-guard/recommend', ['body' => 'I am excellent, truly excellent at everything.'])->assertForbidden();

    $this->actingAs($author)->post('/p/rec-guard/recommend', ['body' => 'A solid engineer to work with on any backend team.'])->assertSessionHas('ok');
    $this->actingAs($author)->post('/p/rec-guard/recommend', ['body' => 'A second attempt that should be refused politely.'])->assertSessionHas('error');
    expect(ProfileRecommendation::count())->toBe(1);

    $private = pf2Candidate('rec-private', false);
    $this->actingAs($author)->post('/p/rec-private/recommend', ['body' => 'Should never reach a private profile page.'])->assertNotFound();
    expect(ProfileRecommendation::where('candidate_profile_id', $private->candidateProfile->id)->count())->toBe(0);
});

it('validates the recommendation body', function () {
    pf2Candidate('rec-validate');
    $author = pf2Other();

    $this->actingAs($author)->post('/p/rec-validate/recommend', ['body' => 'too short'])
        ->assertSessionHasErrors('body');
    expect(ProfileRecommendation::count())->toBe(0);
});

it('only lets the owner decide on their own recommendations', function () {
    $owner = pf2Candidate('rec-own');
    $other = pf2Candidate('rec-other-owner');
    $rec = ProfileRecommendation::create([
        'candidate_profile_id' => $owner->candidateProfile->id, 'author_id' => pf2Other()->id,
        'body' => 'A recommendation that belongs to somebody else entirely.', 'status' => 'pending',
    ]);

    Livewire::actingAs($other)->test(ProfileForm::class)
        ->call('acceptRecommendation', $rec->id)
        ->assertStatus(404);

    expect($rec->fresh()->status)->toBe('pending');
});

it('counts endorsements from other users and never from the owner', function () {
    $owner = pf2Candidate('end-owner');
    $skill = Skill::findOrCreateByName('Laravel');
    $owner->candidateProfile->skills()->sync([$skill->id]);
    $a = pf2Other();
    $b = pf2Other();

    $this->actingAs($a)->post('/p/end-owner/endorse/'.$skill->id)->assertRedirect()->assertSessionHas('ok');
    $this->actingAs($a)->post('/p/end-owner/endorse/'.$skill->id)->assertRedirect();   // duplicate is a no-op
    expect(SkillEndorsement::count())->toBe(1);

    $this->actingAs($b)->post('/p/end-owner/endorse/'.$skill->id)->assertRedirect();
    expect(SkillEndorsement::count())->toBe(2);

    // The owner cannot endorse themselves.
    $this->actingAs($owner)->post('/p/end-owner/endorse/'.$skill->id)->assertForbidden();
    expect(SkillEndorsement::count())->toBe(2);

    // Real count on the page.
    $this->get('/p/end-owner')->assertOk()->assertSee('2 endorsements');
});

it('refuses endorsements for skills the profile does not list or on private profiles', function () {
    $owner = pf2Candidate('end-guard');
    $listed = Skill::findOrCreateByName('PHP');
    $unlisted = Skill::findOrCreateByName('Rust');
    $owner->candidateProfile->skills()->sync([$listed->id]);

    $viewer = pf2Other();
    $this->actingAs($viewer)->post('/p/end-guard/endorse/'.$unlisted->id)->assertNotFound();
    expect(SkillEndorsement::count())->toBe(0);

    $private = pf2Candidate('end-private', false);
    $private->candidateProfile->skills()->sync([$listed->id]);
    $this->actingAs($viewer)->post('/p/end-private/endorse/'.$listed->id)->assertNotFound();
    expect(SkillEndorsement::count())->toBe(0);
});

it('shows the endorsement count in the owner editor', function () {
    $owner = pf2Candidate('end-editor');
    $skill = Skill::findOrCreateByName('MySQL');
    $owner->candidateProfile->skills()->sync([$skill->id]);
    SkillEndorsement::create(['candidate_profile_id' => $owner->candidateProfile->id, 'skill_id' => $skill->id, 'endorser_id' => pf2Other()->id]);

    Livewire::actingAs($owner)->test(ProfileForm::class)
        ->assertSee('MySQL - 1')
        ->assertSee('No recommendations yet.');
});

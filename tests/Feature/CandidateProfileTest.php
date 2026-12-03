<?php

use App\Livewire\Candidate\ProfileForm;
use App\Models\CandidateProfile;
use App\Models\Language;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function validForm(array $over = []): array
{
    return array_merge([
        'full_name' => 'Omar Hassan', 'email' => 'omar@example.test', 'phone' => '+201000000000',
        'current_country' => 'Egypt', 'current_city' => 'Mansoura', 'nationality' => 'Egyptian',
        'headline' => 'Backend developer', 'years_of_experience' => 4, 'current_position' => 'Developer',
        'expected_salary' => 3000, 'salary_currency' => 'USD', 'remote_preference' => 'remote',
        'relocation_preference' => 'maybe', 'work_authorization' => 'Egyptian citizen',
        'requires_visa_sponsorship' => true, 'english_proficiency' => 'advanced',
        'portfolio_url' => 'https://example.test', 'github_url' => 'https://github.com/example', 'linkedin_url' => 'https://linkedin.com/in/example',
    ], $over);
}

it('saves the full profile including relations', function () {
    $user = makeUser();
    $user->candidateProfile->update(['headline' => null]);
    Language::create(['code' => 'ar', 'name' => 'Arabic']);
    $lang = Language::first();

    Livewire::actingAs($user)->test(ProfileForm::class)
        ->set('form', validForm())
        ->set('preferred_countries', 'Germany, Canada, Germany')->set('preferred_cities', 'Berlin')
        ->set('skills_text', 'PHP, Laravel, MySQL, php')
        ->set('languages', [$lang->id => 'native'])
        ->call('addExperience')->set('experiences.0.title', 'Dev')->set('experiences.0.company', 'Acme')->set('experiences.0.start_date', '2020-01-01')
        ->call('addEducation')->set('educations.0.institution', 'Mansoura University')->set('educations.0.end_year', 2024)
        ->call('addCertification')->set('certifications.0.name', 'AWS Cloud Practitioner')
        ->call('save')->assertHasNoErrors()->assertSet('saved', true);

    $p = $user->candidateProfile->fresh()->load(['preferences', 'skills', 'experiences', 'educations', 'certifications', 'languages']);
    expect($p->headline)->toBe('Backend developer')
        ->and($p->requires_visa_sponsorship)->toBeTrue()
        ->and($p->preferences->preferred_countries)->toBe(['Germany', 'Canada'])
        ->and($p->skills->pluck('name')->sort()->values()->all())->toBe(['Laravel', 'MySQL', 'PHP'])
        ->and($p->experiences)->toHaveCount(1)
        ->and($p->educations->first()->institution)->toBe('Mansoura University')
        ->and($p->certifications)->toHaveCount(1)
        ->and($p->languages->first()->pivot->proficiency)->toBe('native')
        ->and($p->completion_percent)->toBeGreaterThan(80);
});

it('validates profile input', function () {
    Livewire::actingAs(makeUser())->test(ProfileForm::class)
        ->set('form', validForm(['email' => 'nope', 'github_url' => 'javascript:alert(1)', 'remote_preference' => 'moon', 'salary_currency' => 'DOLLARS', 'years_of_experience' => -3]))
        ->call('save')->assertHasErrors(['form.email', 'form.github_url', 'form.remote_preference', 'form.salary_currency', 'form.years_of_experience']);
});

it('encrypts phone and work authorization at rest', function () {
    $user = makeUser();
    Livewire::actingAs($user)->test(ProfileForm::class)->set('form', validForm())->call('save')->assertHasNoErrors();

    $raw = DB::table('candidate_profiles')->where('user_id', $user->id)->first();
    expect($raw->phone)->not->toContain('+2010')->and($raw->work_authorization)->not->toContain('citizen');
    expect($user->candidateProfile->fresh()->phone)->toBe('+201000000000');
});

it('only ever edits the signed-in candidate profile and never another user\'s', function () {
    $a = makeUser();
    $b = makeUser();
    $before = $b->candidateProfile->fresh()->toArray();

    Livewire::actingAs($a)->test(ProfileForm::class)->set('form', validForm(['full_name' => 'Changed By A']))->call('save');

    expect($a->candidateProfile->fresh()->full_name)->toBe('Changed By A')
        ->and($b->candidateProfile->fresh()->toArray())->toBe($before);
});

it('does not render another candidate\'s data on the profile page', function () {
    $a = makeUser();
    $b = makeUser();
    $b->candidateProfile->update(['headline' => 'SECRET-HEADLINE-B']);

    $this->actingAs($a)->get('/profile')->assertOk()->assertDontSee('SECRET-HEADLINE-B');
});

it('escapes user-supplied HTML in output', function () {
    $user = makeUser();
    $user->candidateProfile->update(['headline' => '<script>alert(1)</script>']);
    $user->update(['name' => '<img src=x onerror=alert(1)>']);

    $this->actingAs($user->fresh())->get('/profile')->assertDontSee('<script>alert(1)</script>', false);
    $this->actingAs($user->fresh())->get('/dashboard')->assertDontSee('<img src=x onerror=alert(1)>', false);
});

it('calculates completion between 0 and 100', function () {
    $empty = CandidateProfile::factory()->create(['full_name' => null, 'email' => null, 'current_country' => null, 'current_city' => null,
        'headline' => null, 'years_of_experience' => null, 'current_position' => null, 'remote_preference' => null, 'english_proficiency' => null]);
    expect($empty->calculateCompletion())->toBe(0);
    expect(CandidateProfile::factory()->create()->calculateCompletion())->toBeBetween(1, 100);
});

it('enforces one candidate profile per user at the database level', function () {
    $user = makeUser();
    expect(fn () => CandidateProfile::factory()->create(['user_id' => $user->id]))->toThrow(\Illuminate\Database\QueryException::class);
});

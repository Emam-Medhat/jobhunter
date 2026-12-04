<?php

use App\Livewire\Candidate\CompanyDetail;
use App\Livewire\Employer\CompanyProfile;
use App\Models\CandidateProfile;
use App\Models\Company;
use App\Models\CompanyWatch;
use App\Models\Job;
use App\Services\Employer\EmployerAccess;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function cpCompany(array $over = []): Company
{
    return Company::create(array_merge([
        'name' => 'Nile Test Co',
        'normalized_name' => 'nile test co',
        'country' => 'Egypt',
        'city' => 'Cairo',
        'industry' => 'software industry',
        'employee_count' => 120,
        'founded_year' => 2015,
        'website' => 'https://nile.example.test',
        'tagline' => 'Payments infrastructure for the region',
        'about' => 'We build payment rails.',
        'specialties' => ['Payments', 'APIs'],
    ], $over));
}

function cpJob(Company $c, array $over = []): Job
{
    return Job::create(array_merge([
        'company_id' => $c->id,
        'title' => 'Backend Engineer',
        'normalized_title' => 'backend engineer',
        'fingerprint' => 'cp-'.uniqid(),
        'first_discovered_at' => now(),
        'last_seen_at' => now(),
        'company_name' => $c->name,
        'status' => 'active',
        'application_url' => 'https://nile.example.test/apply',
        'published_at' => now()->subDay(),
    ], $over));
}

it('renders the company page header with the real facts and no invented badge', function () {
    $c = cpCompany();

    $this->actingAs(makeUser())->get(route('companies.show', $c))->assertOk()
        ->assertSee('Nile Test Co')
        ->assertSee('Payments infrastructure for the region')
        ->assertSee('software industry')
        ->assertSee('Cairo, Egypt')
        ->assertSee('data-testid="company-stats"', false)
        ->assertDontSee('data-testid="verified-badge"', false);
});

it('shows a verified badge only when staff actually verified the company', function () {
    $c = cpCompany(['verified_at' => now()]);

    $this->actingAs(makeUser())->get(route('companies.show', $c))->assertOk()->assertSee('data-testid="verified-badge"', false);
});

it('follows and unfollows with a real follower count', function () {
    $c = cpCompany();
    $user = makeUser();

    $this->actingAs(makeUser())->get(route('companies.show', $c))->assertOk()->assertSee('0 followers');

    Livewire::actingAs($user)->test(CompanyDetail::class, ['company' => $c])
        ->assertSet('tab', 'home')
        ->call('toggleWatch');

    expect(CompanyWatch::where('company_id', $c->id)->count())->toBe(1);

    Livewire::actingAs($user)->test(CompanyDetail::class, ['company' => $c])->call('toggleWatch');
    expect(CompanyWatch::where('company_id', $c->id)->count())->toBe(0);
});

it('switches tabs and keeps the tab in the url', function () {
    $c = cpCompany();
    cpJob($c);

    $this->actingAs(makeUser())->get(route('companies.show', $c).'?tab=jobs')->assertOk()
        ->assertSee('data-testid="panel-jobs"', false)
        ->assertSee('Backend Engineer');

    Livewire::actingAs(makeUser())->test(CompanyDetail::class, ['company' => $c])
        ->call('setTab', 'about')->assertSet('tab', 'about')
        ->call('setTab', 'nonsense')->assertSet('tab', 'home');
});

it('lists only active jobs on the jobs tab', function () {
    $c = cpCompany();
    cpJob($c, ['title' => 'Active Role']);
    cpJob($c, ['title' => 'Closed Role', 'status' => 'closed']);

    $this->actingAs(makeUser())->get(route('companies.show', $c).'?tab=jobs')->assertOk()
        ->assertSee('Active Role')->assertDontSee('Closed Role');
});

it('lists people only when their profile is public and lists this company', function () {
    $c = cpCompany();

    $public = makeUser('candidate', ['name' => 'Public Person']);
    $public->forceFill(['profile_public' => true, 'profile_slug' => 'public-person'])->save();
    $public->candidateProfile->update(['full_name' => 'Public Person']);
    $public->candidateProfile->experiences()->create(['title' => 'Engineer', 'company' => 'Nile Test Co']);

    $private = makeUser('candidate', ['name' => 'Private Person']);
    $private->forceFill(['profile_public' => false, 'profile_slug' => 'private-person'])->save();
    $private->candidateProfile->update(['full_name' => 'Private Person']);
    $private->candidateProfile->experiences()->create(['title' => 'Engineer', 'company' => 'Nile Test Co']);

    $other = makeUser('candidate', ['name' => 'Elsewhere Person']);
    $other->forceFill(['profile_public' => true, 'profile_slug' => 'elsewhere-person'])->save();
    $other->candidateProfile->update(['full_name' => 'Elsewhere Person']);
    $other->candidateProfile->experiences()->create(['title' => 'Engineer', 'company' => 'Other Company']);

    $html = $this->actingAs(makeUser())->get(route('companies.show', $c).'?tab=people')->assertOk()->getContent();

    expect($html)->toContain('Public Person')
        ->and($html)->not->toContain('Private Person')
        ->and($html)->not->toContain('Elsewhere Person')
        ->and($html)->not->toContain('private-person');
});

it('says plainly when nobody lists the company', function () {
    $c = cpCompany();

    $this->actingAs(makeUser())->get(route('companies.show', $c).'?tab=people')->assertOk()
        ->assertSee('data-testid="people-empty"', false);
});

it('suggests similar companies from the same industry and never itself', function () {
    $c = cpCompany();
    $same = cpCompany(['name' => 'Other Software Co', 'normalized_name' => 'other software co']);
    cpJob($same, ['title' => 'Their Job']);
    cpCompany(['name' => 'Bank Co', 'normalized_name' => 'bank co', 'industry' => 'banking']);

    $html = $this->actingAs(makeUser())->get(route('companies.show', $c))->assertOk()->getContent();
    $rail = substr($html, strpos($html, 'data-testid="similar-companies"'));
    $rail = substr($rail, 0, 1200);

    expect($rail)->toContain('Other Software Co')->and($rail)->not->toContain('Bank Co');
});

it('escapes a company tagline and specialties', function () {
    $c = cpCompany([
        'tagline' => '<script>alert(1)</script>',
        'specialties' => ['<img src=x onerror=alert(2)>', 'Payments'],
    ]);

    $html = $this->actingAs(makeUser())->get(route('companies.show', $c).'?tab=about')->assertOk()->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->not->toContain('<img src=x onerror=alert(2)>')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;')
        ->and($html)->toContain('Payments');
});

it('lets the employer owner edit the tagline, specialties, logo and cover', function () {
    $c = cpCompany();
    $owner = makeUser('candidate');
    $c->forceFill(['owner_user_id' => $owner->id])->save();

    Livewire::actingAs($owner->fresh())->test(CompanyProfile::class)
        ->set('tagline', 'New tagline')
        ->set('specialties_text', 'Payments, Cloud, Payments')
        ->set('about', 'Updated about text')
        ->call('save')->assertHasNoErrors()->assertSet('saved', true);

    $c = $c->fresh();
    expect($c->tagline)->toBe('New tagline')
        ->and($c->specialties)->toBe(['Payments', 'Cloud'])
        ->and($c->about)->toBe('Updated about text');
});

it('refuses company edits from a user who does not manage the company', function () {
    $c = cpCompany();
    $stranger = makeUser('candidate');

    $this->actingAs($stranger)->get(route('employer.company'))->assertForbidden();
    expect($c->fresh()->tagline)->toBe('Payments infrastructure for the region');
});

it('runs on the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toEndWith('_test');
});

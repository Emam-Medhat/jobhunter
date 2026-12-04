<?php

use App\Livewire\Employer\Dashboard;
use App\Livewire\Employer\Jobs as EmployerJobs;
use App\Models\Application;
use App\Models\Company;
use App\Models\EmployerMember;
use App\Models\Job;
use App\Models\User;
use Livewire\Livewire;

function employerWithCompany(string $name = 'Zeta Robotics'): array
{
    $u = User::factory()->create();
    $c = Company::create(['name' => $name, 'normalized_name' => mb_strtolower($name), 'owner_user_id' => $u->id, 'claimed_at' => now()]);
    EmployerMember::create(['company_id' => $c->id, 'user_id' => $u->id, 'role' => 'owner']);

    return [$u, $c];
}

const LONG_DESC = 'We build warehouse robots and need an engineer who can ship firmware and talk to customers.';

it('creates a company for an account and makes it the owner', function () {
    $u = User::factory()->create();
    Livewire::actingAs($u)->test(Dashboard::class)
        ->set('name', 'Nile Freight')->set('country', 'Egypt')->call('createCompany')->assertHasNoErrors();
    $c = Company::where('name', 'Nile Freight')->first();
    expect($c->owner_user_id)->toBe($u->id)->and($c->verified_at)->toBeNull()
        ->and(EmployerMember::where('company_id', $c->id)->where('user_id', $u->id)->value('role'))->toBe('owner');
});

it('refuses to create a duplicate of a directory company instead of guessing a match', function () {
    Company::create(['name' => 'Acme', 'normalized_name' => 'acme']);
    $u = User::factory()->create();
    Livewire::actingAs($u)->test(Dashboard::class)->set('name', 'Acme')->call('createCompany')->assertHasErrors('name');
    expect(Company::where('normalized_name', 'acme')->count())->toBe(1)->and(Company::where('owner_user_id', $u->id)->count())->toBe(0);
});

it('posts a job that goes live on the public list and records who posted it', function () {
    [$u, $c] = employerWithCompany();
    Livewire::actingAs($u)->test(EmployerJobs::class)
        ->set('title', 'Firmware Engineer')->set('description', LONG_DESC)->set('application_url', 'https://zeta.example/apply')->set('location', 'Cairo, Egypt')
        ->call('post')->assertHasNoErrors();
    $j = Job::where('title', 'Firmware Engineer')->first();
    expect($j->company_id)->toBe($c->id)->and($j->posted_by_user_id)->toBe($u->id)->and($j->status)->toBe('active');
    $this->actingAs($u)->get('/jobs/'.$j->id)->assertOk()->assertSee('Firmware Engineer');
});

it('validates the posting and the salary range', function () {
    [$u] = employerWithCompany();
    Livewire::actingAs($u)->test(EmployerJobs::class)->set('title', 'x')->set('description', 'short')->call('post')->assertHasErrors(['title', 'description', 'application_url']);
    Livewire::actingAs($u)->test(EmployerJobs::class)->set('title', 'Valid Title')->set('description', LONG_DESC)->set('application_url', 'https://zeta.example/apply')
        ->set('salary_min', 5000)->set('salary_max', 100)->call('post')->assertHasErrors('salary_max');
});

it('strips scripts from an employer description', function () {
    [$u] = employerWithCompany();
    Livewire::actingAs($u)->test(EmployerJobs::class)->set('title', 'Safe Role')
        ->set('application_url', 'https://zeta.example/apply')->set('description', LONG_DESC.'<script>window.__x=1</script><b>ok</b>')->call('post');
    expect(Job::where('title', 'Safe Role')->value('description'))->not->toContain('<script');
});

it('lets a user without a company post nothing', function () {
    $u = User::factory()->create();
    Livewire::actingAs($u)->test(EmployerJobs::class)->set('title', 'Ghost Role')->set('description', LONG_DESC)->set('application_url', 'https://zeta.example/apply')->call('post')->assertForbidden();
    expect(Job::where('title', 'Ghost Role')->count())->toBe(0);
});

it('only lets a company close its own postings', function () {
    [$a, $ca] = employerWithCompany('Alpha Co');
    [$b] = employerWithCompany('Beta Co');
    Livewire::actingAs($a)->test(EmployerJobs::class)->set('title', 'Alpha Role')->set('description', LONG_DESC)->set('application_url', 'https://zeta.example/apply')->call('post');
    $j = Job::where('title', 'Alpha Role')->first();

    try {
        Livewire::actingAs($b)->test(EmployerJobs::class)->call('toggleStatus', $j->id);
    } catch (\Throwable $e) {
        // Livewire may rethrow ModelNotFoundException or swallow it; the outcome matters.
    }
    expect($j->fresh()->status)->toBe('active');

    Livewire::actingAs($a)->test(EmployerJobs::class)->call('toggleStatus', $j->id);
    expect($j->fresh()->status)->toBe('closed');
});

it('shows a company only its own candidates and blocks other accounts', function () {
    [$a, $ca] = employerWithCompany('Alpha Co');
    [$b, $cb] = employerWithCompany('Beta Co');
    $ja = Job::create(['title' => 'Alpha Role', 'normalized_title' => 'alpha role', 'company_id' => $ca->id, 'company_name' => 'Alpha Co', 'fingerprint' => 'fa', 'application_url' => 'https://a.example/apply', 'status' => 'active', 'posted_by_user_id' => $a->id, 'first_discovered_at' => now(), 'last_seen_at' => now()]);
    $cand = User::factory()->create();
    Application::create(['user_id' => $cand->id, 'job_id' => $ja->id, 'title' => 'Alpha Role', 'company_name' => 'Alpha Co', 'stage' => 'applied', 'marked_applied_at' => now()]);

    $this->actingAs($a)->get('/employer/candidates')->assertOk()->assertSee('Alpha Role');
    $this->actingAs($b)->get('/employer/candidates')->assertOk()->assertDontSee('Alpha Role');
    $this->actingAs(User::factory()->create())->get('/employer/candidates')->assertRedirect(route('employer.dashboard'));
});

it('updates only the own company profile and requires sign in', function () {
    [$u, $c] = employerWithCompany();
    Livewire::actingAs($u)->test(\App\Livewire\Employer\CompanyProfile::class)->set('about', 'We make robots.')->set('website', 'https://zeta.example')->call('save')->assertHasNoErrors();
    expect($c->fresh()->about)->toBe('We make robots.');
    $this->actingAs(User::factory()->create())->get('/employer/company')->assertForbidden();
    auth()->logout();
    $this->get('/employer')->assertRedirect('/login');
});

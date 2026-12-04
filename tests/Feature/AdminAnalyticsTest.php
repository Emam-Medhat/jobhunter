<?php

use App\Models\Application;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;

function analyticsJob(Company $company): Job
{
    return Job::create([
        'title' => 'Analytics Role', 'normalized_title' => 'analytics role', 'company_id' => $company->id,
        'company_name' => $company->name, 'status' => 'active', 'application_url' => 'https://example.test/job',
        'fingerprint' => sha1('analytics-'.uniqid()), 'first_discovered_at' => now(), 'last_seen_at' => now(),
    ]);
}

it('shows real counts on the admin analytics page', function () {
    $admin = makeUser('admin');
    $candidate = makeUser('candidate');
    $company = Company::create(['name' => 'Metrics Co', 'normalized_name' => 'metrics co']);
    analyticsJob($company);

    Application::create(['user_id' => $candidate->id, 'title' => 'Role A', 'company_name' => 'Metrics Co', 'stage' => 'applied']);
    Application::create(['user_id' => $candidate->id, 'title' => 'Role B', 'company_name' => 'Metrics Co', 'stage' => 'interview']);

    $page = $this->actingAs($admin)->get('/admin/analytics')->assertOk();

    $page->assertSee('data-testid="metric-applications-total"', false)
        ->assertSee('data-testid="stage-applied"', false)
        ->assertSee('Metrics Co')
        ->assertSee('Companies with the most jobs');

    $html = $page->getContent();
    expect($html)->toContain('data-testid="stage-applied">1<');
    expect($html)->toContain('data-testid="stage-interview">1<');
    expect($html)->toContain('data-testid="stage-hired">0<');
    expect($html)->toContain('data-testid="metric-jobs-total">1<');
});

it('keeps the analytics page away from a candidate', function () {
    $candidate = makeUser('candidate');

    $this->actingAs($candidate)->get('/admin/analytics')->assertForbidden();
});

it('shows the page in Arabic with RTL for an Arabic-speaking admin', function () {
    $admin = makeUser('admin', ['locale' => 'ar']);

    $this->actingAs($admin)->get('/admin/analytics')->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee('التحليلات');
});

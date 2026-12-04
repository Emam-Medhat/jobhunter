<?php

use App\Models\Application;
use App\Models\Job;
use App\Models\JobUserState;
use App\Models\User;

function dashJob(int $n = 1): Job
{
    return Job::create([
        'title' => "Dash Job $n", 'normalized_title' => "dash job $n", 'company_name' => 'Acme', 'location' => 'Cairo, Egypt',
        'application_url' => "https://example.com/dash/$n", 'fingerprint' => hash('sha256', 'dash'.$n.microtime()),
        'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now(),
    ]);
}

it('shows only the signed-in user pipeline numbers', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    $job = dashJob();

    Application::create(['user_id' => $a->id, 'job_id' => $job->id, 'title' => $job->title, 'company_name' => 'Acme', 'stage' => 'interview']);
    Application::create(['user_id' => $b->id, 'job_id' => $job->id, 'title' => $job->title, 'company_name' => 'Acme', 'stage' => 'applied']);
    JobUserState::create(['user_id' => $a->id, 'job_id' => $job->id, 'saved' => true]);

    $r = $this->actingAs($a)->get('/dashboard')->assertOk();
    $r->assertSee('data-testid="dash-stat-applications"', false);
    $r->assertSee('Dash Job 1');
    $r->assertSee('Interview');
    $r->assertSee('<strong>1</strong>', false);
});

it('renders zeroes and an empty-pipeline note for a new account', function () {
    $u = User::factory()->create();
    $r = $this->actingAs($u)->get('/dashboard')->assertOk();
    $r->assertSee('Nothing in the pipeline yet.');
    $r->assertSee('data-testid="dash-stat-applications"', false);
    $r->assertSee('<strong>0</strong>', false);
});

it('keeps every dashboard section for an empty account', function () {
    $u = User::factory()->create();
    $r = $this->actingAs($u)->get('/dashboard')->assertOk();
    foreach (['dash-profile', 'dash-cvs', 'dash-analysis', 'dash-applications', 'dash-matches', 'dash-missing', 'dash-versions', 'dash-history'] as $id) {
        $r->assertSee('data-testid="'.$id.'"', false);
    }
    $r->assertSee('Welcome back, <bdi>'.e($u->name).'</bdi>', false);
});

it('requires sign in', function () {
    $this->get('/dashboard')->assertRedirect('/login');
});

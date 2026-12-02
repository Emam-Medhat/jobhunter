<?php

use App\Livewire\Candidate\Market;
use App\Models\Job;
use App\Models\MarketSnapshot;
use App\Services\Market\MarketStats;
use Livewire\Livewire;

function fJob(int $n, array $o = []): Job
{
    return Job::create(array_merge(['title' => "F Job $n", 'normalized_title' => "f job $n", 'company_name' => "FCo".($n % 3), 'location' => 'Cairo', 'country' => $n % 2 ? 'Egypt' : 'UAE', 'workplace_type' => $n % 2 ? 'remote' : 'onsite', 'application_url' => "https://e.test/f$n", 'description' => '<p>We use Laravel and MySQL.</p>', 'fingerprint' => hash('sha256', "fj$n"), 'status' => 'active', 'first_discovered_at' => now()->subDays($n), 'last_seen_at' => now(), 'published_at' => now()->subDays($n)], $o));
}

it('snapshot stores real counts: countries, workplace share, top companies, weekly new', function () {
    foreach (range(1, 6) as $i) { fJob($i); }
    fJob(7, ['status' => 'expired', 'country' => 'Egypt']);
    $s = MarketStats::snapshot();
    expect($s->active_jobs)->toBe(6);
    expect($s->payload['overview']['by_country'])->toBe(['Egypt' => 3, 'UAE' => 3]);
    expect($s->payload['overview']['by_workplace']['remote'])->toBe(3);
    expect($s->payload['overview']['top_companies']['FCo0'])->toBe(2);
    expect($s->payload['overview']['new_per_week'])->toHaveCount(4);
    expect(array_sum(array_column($s->payload['overview']['new_per_week'], 'new')))->toBe(7); // expired jobs were still discovered
});

it('skills demand counts active job texts through the same known-skill extraction matching uses', function () {
    fJob(1); fJob(2, ['description' => '<p>Only python here.</p>']); fJob(3, ['status' => 'expired']);
    $skills = MarketStats::skillsDemand();
    expect($skills['laravel'] ?? null)->toBe(1)->and($skills['mysql'] ?? null)->toBe(1)->and($skills['python'] ?? null)->toBe(1);
});

it('salary benchmarks need at least 2 stated-period USD jobs per title and use real min/median/max', function () {
    // Raw stated salary fields; the model's saving hook derives the USD-year estimates (USD->USD at rate 1, stated yearly period).
    fJob(1, ['normalized_title' => 'backend engineer', 'salary_min' => 60000, 'salary_max' => 80000, 'salary_currency' => 'USD', 'description' => '<p>Salary: $60,000 - $80,000 per year.</p>']);
    fJob(2, ['normalized_title' => 'backend engineer', 'salary_min' => 80000, 'salary_max' => 120000, 'salary_currency' => 'USD', 'description' => '<p>Salary: $80,000 - $120,000 per year.</p>']);
    fJob(3, ['normalized_title' => 'designer', 'salary_min' => 50000, 'salary_max' => 60000, 'salary_currency' => 'USD', 'description' => '<p>Salary: $50,000 - $60,000 per year.</p>']); // alone: excluded
    $b = collect(MarketStats::salaryBenchmarks());
    expect($b)->toHaveCount(1);
    expect($b->first())->toBe(['title' => 'backend engineer', 'jobs' => 2, 'min' => 60000, 'median' => 85000, 'max' => 120000]);
});

it('market page renders the latest snapshot; admin can compute, a candidate cannot', function () {
    $cand = makeUser('candidate'); $admin = makeUser('super_admin');
    Livewire::actingAs($cand)->test(Market::class)->assertSee('No snapshot yet')->assertDontSee('compute-snapshot');
    Livewire::actingAs($cand)->test(Market::class)->call('compute')->assertStatus(403);
    expect(MarketSnapshot::count())->toBe(0);
    fJob(1);
    Livewire::actingAs($admin)->test(Market::class)->call('compute')->assertSee('computed from 1 active jobs');
    expect(MarketSnapshot::count())->toBe(1);
    Livewire::actingAs($cand)->test(Market::class)
        ->assertSee('Snapshot #')->assertSee('Jobs by country')->assertSee('Skills in demand')
        ->assertSee('Egypt')->assertSee('Not enough salary data yet');
});

it('command stores a snapshot; guests are redirected', function () {
    fJob(1); fJob(2);
    $this->artisan('market:snapshot')->assertSuccessful();
    expect(MarketSnapshot::count())->toBe(1)->and(MarketSnapshot::first()->active_jobs)->toBe(2);
    $this->get('/market')->assertRedirect('/login');
});

<?php

use App\Models\Job;
use App\Services\Jobs\JobSearch;
use Illuminate\Support\Facades\DB;

function aj(array $o = []): Job
{
    static $n = 0; $n++;

    return Job::create(array_merge(['title' => "Job $n", 'normalized_title' => "job $n", 'company_name' => 'Co', 'location' => 'Cairo, Egypt', 'country' => 'Egypt', 'workplace_type' => 'onsite', 'application_url' => 'https://e.test/'.$n,
        'description' => '<p>'.str_repeat('Build things. ', 40).'</p>', 'fingerprint' => hash('sha256', "aj$n"), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now()], $o));
}
function ajTitles(array $f): array { return JobSearch::query($f)->pluck('title')->all(); }

it('stores the four remote_eligibility values and null for non-remote jobs', function () {
    expect(aj()->remote_eligibility)->toBeNull();
    expect(aj(['workplace_type' => 'remote', 'location' => 'Remote - UAE', 'country' => 'United Arab Emirates'])->remote_eligibility)->toBe('confirmed_target')
        ->and(aj(['workplace_type' => 'remote', 'location' => 'Cairo'])->remote_eligibility)->toBe('location_only')
        ->and(aj(['workplace_type' => 'remote', 'location' => 'Abu Dhabi, UAE; APAC - Remote', 'country' => 'United Arab Emirates'])->remote_eligibility)->toBe('other_regions')
        ->and(aj(['workplace_type' => 'remote', 'location' => 'Remote - Oman', 'description' => 'Candidates must reside in the UK.', 'country' => 'Oman'])->remote_eligibility)->toBe('other_regions')
        ->and(aj(['workplace_type' => 'remote', 'location' => 'Worldwide', 'country' => null])->remote_eligibility)->toBe('unknown');
});

it('Gulf & Egypt Only + Remote shows confirmed_target only, while the other modes and All Jobs keep the rest and nothing is deleted', function () {
    aj(['title' => 'Confirmed', 'workplace_type' => 'remote', 'location' => 'Remote, KSA', 'country' => 'Saudi Arabia']);
    aj(['title' => 'LocOnly', 'workplace_type' => 'remote', 'location' => 'Riyadh', 'country' => 'Saudi Arabia']);
    aj(['title' => 'Mixed', 'workplace_type' => 'remote', 'location' => 'Dubai, UAE; Europe - Remote', 'country' => 'United Arab Emirates']);
    aj(['title' => 'Onsite Cairo']);
    expect(ajTitles(['gulf_only' => '1', 'remote' => '1']))->toBe(['Confirmed'])
        ->and(ajTitles(['gulf_only' => '1']))->toContain('LocOnly')->toContain('Mixed')->toContain('Onsite Cairo')
        ->and(ajTitles(['remote' => '1']))->toHaveCount(3)          // All Jobs + Remote: nothing hidden
        ->and(ajTitles([]))->toHaveCount(4)->and(Job::count())->toBe(4);
});

it('backfill fills existing rows without touching source fields or updated_at, is repeatable and deletes nothing', function () {
    $j = aj(['workplace_type' => 'remote', 'location' => 'Remote - UAE', 'country' => 'United Arab Emirates', 'salary_min' => 50, 'salary_max' => 70, 'salary_currency' => 'USD', 'description' => 'Pay is per hour. '.str_repeat('x ', 80)]);
    DB::table('jobs')->where('id', $j->id)->update(['remote_eligibility' => null, 'quality_score' => null, 'quality_scored_at' => null, 'salary_period' => null, 'salary_max_usd_year' => null, 'updated_at' => '2026-01-02 03:04:05']);
    $before = DB::table('jobs')->where('id', $j->id)->first(['title', 'location', 'description', 'salary_min', 'salary_max', 'country', 'updated_at', 'fingerprint']);
    $this->artisan('jobs:backfill-intelligence')->expectsOutputToContain('Updated 1 jobs')->assertExitCode(0);
    $row = DB::table('jobs')->where('id', $j->id)->first();
    expect($row->remote_eligibility)->toBe('confirmed_target')->and($row->quality_score)->toBeGreaterThan(50)->and($row->salary_period)->toBe('hour')->and($row->salary_period_basis)->toBe('stated')
        ->and((int) $row->salary_max_usd_year)->toBe(70 * 2080);
    foreach ((array) $before as $k => $v) { expect($row->$k)->toBe($v); }
    $this->artisan('jobs:backfill-intelligence')->expectsOutputToContain('Updated 0 jobs')->assertExitCode(0);
    expect(Job::count())->toBe(1);
});

it('scores quality from what the posting actually contains', function () {
    $full = aj(['employment_type' => 'full_time', 'salary_min' => 1, 'salary_max' => 2, 'salary_currency' => 'USD']);
    $thin = aj(['description' => 'Short', 'location' => '', 'country' => null, 'workplace_type' => null, 'published_at' => null, 'application_url' => 'http://x.test']);
    expect($full->quality_score)->toBe(100)->and($thin->quality_score)->toBe(0)->and($full->quality_details['description'])->toBe(35);
});

it('normalises salary only when it can: stated period, assumed yearly for large numbers, nothing for unknown currency or small unlabeled numbers', function () {
    $m = aj(['salary_min' => 3000, 'salary_max' => 4000, 'salary_currency' => 'USD', 'description' => 'Salary per month. '.str_repeat('x ', 80)]);
    $a = aj(['salary_min' => 60000, 'salary_max' => 80000, 'salary_currency' => 'EUR', 'description' => 'No period stated. '.str_repeat('x ', 80)]);
    $small = aj(['salary_min' => 30, 'salary_max' => 40, 'salary_currency' => 'USD', 'description' => 'No period. '.str_repeat('x ', 80)]);
    $unk = aj(['salary_min' => 60000, 'salary_max' => 80000, 'salary_currency' => 'XYZ']);
    $none = aj();
    expect([$m->salary_period, $m->salary_period_basis, $m->salary_max_usd_year])->toBe(['month', 'stated', 48000])
        ->and([$a->salary_period, $a->salary_period_basis, $a->salary_max_usd_year])->toBe(['year', 'assumed', (int) round(80000 * 1.08)])
        ->and($small->salary_period)->toBeNull()->and($small->salary_max_usd_year)->toBeNull()
        ->and($unk->salary_period)->toBe('year')->and($unk->salary_max_usd_year)->toBeNull()
        ->and($none->salary_period)->toBeNull();
});

it('job intelligence page is staff only and shows real counts', function () {
    aj(['workplace_type' => 'remote', 'location' => 'Remote - UAE', 'country' => 'United Arab Emirates']);
    aj();
    \Livewire\Livewire::actingAs(makeUser('candidate'))->test(\App\Livewire\Admin\JobIntelligence::class)->assertForbidden();
    \Livewire\Livewire::actingAs(makeUser('super_admin'))->test(\App\Livewire\Admin\JobIntelligence::class)
        ->assertOk()->assertSee('Remote eligibility (2 jobs)')->assertSee('Confirmed for Gulf/Egypt: ')->assertSee('No import runs recorded');
});

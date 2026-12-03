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

it('separates "country mentioned" from "explicitly allowed" and records the evidence text', function () {
    expect(aj()->remote_eligibility)->toBeNull();
    $label = aj(['workplace_type' => 'remote', 'location' => 'Remote - UAE', 'country' => 'United Arab Emirates', 'description' => 'Join us.']);
    $allowed = aj(['workplace_type' => 'remote', 'location' => 'Remote', 'country' => 'Egypt', 'description' => 'This role is remote within Egypt only.']);
    expect($label->remote_eligibility)->toBe('country_mentioned')->and($label->remote_eligibility_evidence)->toContain('Remote - UAE')
        ->and($allowed->remote_eligibility)->toBe('explicit_allowed')->and($allowed->remote_eligibility_evidence)->toContain('remote within egypt')
        ->and(aj(['workplace_type' => 'remote', 'location' => 'Cairo', 'description' => 'Hi'])->remote_eligibility)->toBe('location_only')
        ->and(aj(['workplace_type' => 'remote', 'location' => 'Abu Dhabi, UAE; APAC - Remote', 'country' => 'United Arab Emirates'])->remote_eligibility)->toBe('other_regions')
        ->and(aj(['workplace_type' => 'remote', 'location' => 'Remote - Oman', 'description' => 'Candidates must reside in the UK.', 'country' => 'Oman'])->remote_eligibility)->toBe('other_regions')
        ->and(aj(['workplace_type' => 'remote', 'location' => 'Worldwide', 'country' => null])->remote_eligibility)->toBe('unknown');
});

it('Gulf & Egypt Only + Remote shows only explicitly allowed jobs; a country label alone is not shown as confirmed; All Jobs keeps everything', function () {
    aj(['title' => 'Allowed', 'workplace_type' => 'remote', 'location' => 'Remote', 'country' => 'Saudi Arabia', 'description' => 'Candidates must be based in Saudi Arabia. '.str_repeat('x ', 80)]);
    aj(['title' => 'LabelOnly', 'workplace_type' => 'remote', 'location' => 'Remote, KSA', 'country' => 'Saudi Arabia']);
    aj(['title' => 'LocOnly', 'workplace_type' => 'remote', 'location' => 'Riyadh', 'country' => 'Saudi Arabia']);
    aj(['title' => 'Mixed', 'workplace_type' => 'remote', 'location' => 'Dubai, UAE; Europe - Remote', 'country' => 'United Arab Emirates']);
    aj(['title' => 'Onsite Cairo']);
    expect(ajTitles(['gulf_only' => '1', 'remote' => '1']))->toBe(['Allowed'])
        ->and(ajTitles(['gulf_only' => '1']))->toContain('LabelOnly')->toContain('LocOnly')->toContain('Mixed')->toContain('Onsite Cairo')
        ->and(ajTitles(['remote' => '1']))->toHaveCount(4)
        ->and(ajTitles([]))->toHaveCount(5)->and(Job::count())->toBe(5);
});

it('backfill fills existing rows without touching source fields or updated_at, is repeatable and deletes nothing', function () {
    $j = aj(['workplace_type' => 'remote', 'location' => 'Remote', 'country' => 'United Arab Emirates', 'salary_min' => 50, 'salary_max' => 70, 'salary_currency' => 'USD', 'description' => 'Remote within the UAE. Pay is per hour. '.str_repeat('x ', 80)]);
    DB::table('jobs')->where('id', $j->id)->update(['remote_eligibility' => null, 'quality_score' => null, 'completeness_score' => null, 'quality_scored_at' => null, 'salary_period' => null, 'salary_max_usd_year' => null, 'salary_fx_rate' => null, 'updated_at' => '2026-01-02 03:04:05']);
    $before = DB::table('jobs')->where('id', $j->id)->first(['title', 'location', 'description', 'salary_min', 'salary_max', 'salary_currency', 'country', 'updated_at', 'fingerprint']);
    $this->artisan('jobs:backfill-intelligence')->expectsOutputToContain('Updated 1 jobs')->assertExitCode(0);
    $row = DB::table('jobs')->where('id', $j->id)->first();
    expect($row->remote_eligibility)->toBe('explicit_allowed')->and($row->completeness_score)->toBeGreaterThan(50)->and($row->quality_score)->not->toBeNull()
        ->and($row->salary_period)->toBe('hour')->and((int) $row->salary_max_usd_year)->toBe(70 * 2080)->and((float) $row->salary_fx_rate)->toBe(1.0)->and($row->salary_fx_date)->toBe('2026-12-02');
    foreach ((array) $before as $k => $v) { expect($row->$k)->toBe($v); }
    $this->artisan('jobs:backfill-intelligence')->expectsOutputToContain('Updated 0 jobs')->assertExitCode(0);
    $this->artisan('jobs:backfill-intelligence --all')->expectsOutputToContain('Updated 1 jobs')->assertExitCode(0);
    expect(DB::table('jobs')->where('id', $j->id)->value('updated_at'))->toBe('2026-01-02 03:04:05')->and(Job::count())->toBe(1);
});

it('completeness_score counts filled fields and is independent of quality_score', function () {
    $full = aj(['employment_type' => 'full_time', 'salary_min' => 1, 'salary_max' => 2, 'salary_currency' => 'USD']);
    $thin = aj(['description' => 'Short', 'location' => '', 'country' => null, 'workplace_type' => null, 'published_at' => null, 'application_url' => 'http://x.test']);
    expect($full->completeness_score)->toBe(100)->and($thin->completeness_score)->toBe(0)->and($full->completeness_details['description'])->toBe(35)
        ->and($full->quality_score)->not->toBe($full->completeness_score);
});

it('quality_score follows the documented rules', function () {
    $now = now();
    $mk = fn (array $o) => (function () use ($o) { $j = new Job(array_merge(['title' => 't', 'description' => 'plain', 'application_url' => 'https://acme.example/jobs/1'], $o)); $j->last_seen_at = $o['seen'] ?? now(); return $j; })();
    [$s, $d] = \App\Services\Jobs\JobQuality::score($mk(['description' => "<h3>Requirements</h3>\n<ul><li>a</li></ul>", 'salary_max' => 5, 'salary_period' => 'year']), 2, $now);
    expect($d)->toBe(['freshness' => 25, 'corroboration' => 15, 'direct_apply' => 15, 'salary' => 15, 'structure' => 15, 'red_flags' => 15])->and($s)->toBe(100);
    [$s2, $d2] = \App\Services\Jobs\JobQuality::score($mk(['application_url' => 'https://www.linkedin.com/jobs/1', 'salary_max' => 5, 'seen' => now()->subDays(40), 'description' => 'Pay a registration fee. Contact us on WhatsApp. Mail jobs@gmail.com']), 1, $now);
    expect($d2)->toBe(['freshness' => 5, 'corroboration' => 5, 'direct_apply' => 7, 'salary' => 7, 'structure' => 0, 'red_flags' => 0])->and($s2)->toBe(24);
    [, $d3] = \App\Services\Jobs\JobQuality::score($mk(['application_url' => 'http://x.test', 'seen' => now()->subDays(200)]), 0, $now);
    expect($d3['freshness'])->toBe(0)->and($d3['direct_apply'])->toBe(0)->and($d3['corroboration'])->toBe(0);
    expect(array_sum(\App\Services\Jobs\JobQuality::WEIGHTS))->toBe(100);
});

it('salary keeps the original figures, stores the rate, source and date, and never assumes a period from a big number', function () {
    $m = aj(['salary_min' => 3000, 'salary_max' => 4000, 'salary_currency' => 'USD', 'description' => 'Salary per month. '.str_repeat('x ', 80)]);
    $big = aj(['salary_min' => 60000, 'salary_max' => 80000, 'salary_currency' => 'EUR', 'description' => 'No period stated. '.str_repeat('x ', 80)]);
    $y = aj(['salary_min' => 60000, 'salary_max' => 80000, 'salary_currency' => 'EUR', 'description' => 'Annual salary. '.str_repeat('x ', 80)]);
    $unk = aj(['salary_min' => 60000, 'salary_max' => 80000, 'salary_currency' => 'XYZ', 'description' => 'Paid yearly.']);
    expect([$m->salary_min, $m->salary_max, $m->salary_currency, $m->salary_period, $m->salary_max_usd_year, $m->salary_fx_source])->toBe([3000, 4000, 'USD', 'month', 48000, config('fx.source')])
        ->and($big->salary_period)->toBeNull()->and($big->salary_max_usd_year)->toBeNull()->and($big->salary_fx_rate)->toBeNull()
        ->and([$big->salary_min, $big->salary_max, $big->salary_currency])->toBe([60000, 80000, 'EUR'])
        ->and([$y->salary_period, $y->salary_period_basis, $y->salary_max_usd_year, $y->salary_fx_date->toDateString()])->toBe(['year', 'stated', (int) round(80000 * 1.08), '2026-12-02'])
        ->and($unk->salary_period)->toBe('year')->and($unk->salary_max_usd_year)->toBeNull();
});

it('source reliability: rates, consecutive failures, latency, last success, and no verdict on a small sample', function () {
    $sid = DB::table('sources')->insertGetId(array_merge(['name' => 'Rel', 'key' => 'rel', 'created_at' => now(), 'updated_at' => now()], []));
    $t = now()->subHours(30);
    $add = function (string $o, int $secs) use (&$t, $sid) { $t = $t->copy()->addHour(); DB::table('source_scan_logs')->insert(['source_id' => $sid, 'outcome' => $o, 'started_at' => $t, 'finished_at' => $t->copy()->addSeconds($secs)]); };
    foreach ([2, 4, 6] as $s) { $add('success', $s); }
    $add('failure', 10); $add('failure', 20); $add('rate_limited', 1);
    DB::table('source_scan_logs')->insert(['source_id' => $sid, 'outcome' => 'skipped', 'started_at' => now(), 'finished_at' => now()]);
    $r = \App\Services\Sources\SourceReliability::for($sid);
    expect($r['runs'])->toBe(6)->and($r['success_rate'])->toBe(50.0)->and($r['failure_rate'])->toBe(33.3)->and($r['rate_limited'])->toBe(1)->and($r['consecutive_failures'])->toBe(3)
        ->and($r['latency_median_s'])->toBe(5.0)->and($r['last_success_at'])->not->toBeNull()->and($r['verdict'])->toBe('insufficient data');
    for ($i = 0; $i < 20; $i++) { $add('success', 1); }
    $r2 = \App\Services\Sources\SourceReliability::for($sid);
    expect($r2['consecutive_failures'])->toBe(0)->and($r2['verdict'])->toBe('degraded')->and($r2['runs'])->toBe(26);
});

it('job intelligence page is staff only and shows real counts and reliability', function () {
    aj(['workplace_type' => 'remote', 'location' => 'Remote', 'country' => 'Egypt', 'description' => 'Remote within Egypt.']);
    aj();
    DB::table('sources')->insert(['name' => 'Rel2', 'key' => 'rel2', 'created_at' => now(), 'updated_at' => now()]);
    \Livewire\Livewire::actingAs(makeUser('candidate'))->test(\App\Livewire\Admin\JobIntelligence::class)->assertForbidden();
    \Livewire\Livewire::actingAs(makeUser('super_admin'))->test(\App\Livewire\Admin\JobIntelligence::class)
        ->assertOk()->assertSee('Remote eligibility (2 jobs)')->assertSee('explicitly allows')->assertSee('insufficient data')->assertSee('No import runs recorded');
});

it('job detail shows scores, salary estimate with rate source/date, eligibility with evidence, and last verified', function () {
    $j = aj(['workplace_type' => 'remote', 'location' => 'Remote', 'country' => 'Egypt', 'salary_min' => 1000, 'salary_max' => 2000, 'salary_currency' => 'EUR', 'description' => 'Remote within Egypt. Salary per month. '.str_repeat('x ', 80)]);
    \Livewire\Livewire::test(\App\Livewire\Candidate\JobDetail::class, ['job' => $j])->assertOk()
        ->assertSee('Completeness')->assertSee('Quality')->assertSee('This is an estimate')->assertSee('2026-12-02')->assertSee('not confirmed by the employer')->assertSee('Last verified');
});

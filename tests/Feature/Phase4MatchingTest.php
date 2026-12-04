<?php

use App\Jobs\RecomputeMatches;
use App\Livewire\Candidate\Matches;
use App\Models\CandidateProfile;
use App\Models\Cv;
use App\Models\CvParsed;
use App\Models\Job;
use App\Models\JobMatch;
use App\Services\Matching\Candidate;
use App\Services\Matching\MatchEngine;
use App\Services\Matching\MatchService;
use App\Services\Matching\Text;
use App\Services\Matching\Weights;
use App\Services\Settings;
use Livewire\Livewire;

function mj(array $o = []): Job
{
    static $n = 0; $n++;

    return Job::create(array_merge(['title' => "Backend Developer $n", 'normalized_title' => "bd $n", 'company_name' => 'Acme', 'location' => 'Cairo, Egypt', 'country' => 'Egypt', 'city' => 'Cairo', 'workplace_type' => 'onsite',
        'employment_type' => 'full_time', 'description' => '<p>We use PHP, Laravel and MySQL. 3+ years of experience required.</p>', 'application_url' => 'https://example.com/'.$n,
        'fingerprint' => hash('sha256', "m$n".microtime()), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now()], $o));
}
function candidateWithCv($u, array $data = [], array $profile = []): Cv
{
    $cv = Cv::create(['user_id' => $u->id, 'version' => 1, 'original_name' => 'cv.pdf', 'storage_path' => 'cvs/x', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => str_repeat('a', 64), 'is_default' => true, 'extraction_status' => 'ok']);
    CvParsed::create(['cv_id' => $cv->id, 'parser_version' => 't', 'data' => array_merge(['full_name' => 'T', 'location' => 'Cairo, Egypt', 'skills' => ['PHP', 'Laravel', 'MySQL', 'Docker'],
        'experience' => [['title' => 'Senior Backend Developer', 'company' => 'X', 'start' => 'Jan 2018', 'end' => 'Present', 'description' => '']]], $data)]);
    // makeUser() fills the profile with faker values (headline, country, years, remote preference), and those feed the score.
    // A random "Marketing ..." headline made the bad-match test score 33 instead of under 30. Pin them here; callers still override.
    $pinned = ['headline' => 'Senior Backend Developer', 'current_position' => 'Senior Backend Developer', 'current_country' => 'Egypt', 'current_city' => 'Cairo',
        'years_of_experience' => 6, 'remote_preference' => 'onsite', 'expected_salary' => null];
    CandidateProfile::updateOrCreate(['user_id' => $u->id], $profile + $pinned + ['full_name' => 'T']);

    return $cv;
}
function sc($u, Job $j, ?array $w = null): array { return MatchEngine::score(Candidate::for($u->fresh()), $j, $w ?? Weights::get()); }

it('finds skills as whole words and phrases and does not match inside other words', function () {
    $s = Text::skills('<p>PHP 8, Laravel/Vue.js, Node.js and "machine learning". Javascript not Java? Also c++ and k8s.</p> Therapist');
    expect(array_keys($s))->toContain('php', 'laravel', 'vue', 'node.js', 'machine learning', 'javascript', 'java', 'c++', 'kubernetes')->not->toContain('r');
    expect(array_keys(Text::skills('Therapist and enterprise')))->toBe([]);
});

it('reads seniority and required years from job text', function () {
    expect(Text::seniority('Senior Program Manager'))->toBe(3)->and(Text::seniority('Sr. Solutions Architect'))->toBe(3)->and(Text::seniority('Engineering Manager'))->toBe(4)
        ->and(Text::seniority('Director of Sales'))->toBe(5)->and(Text::seniority('Junior Dev'))->toBe(1)->and(Text::seniority('Developer'))->toBeNull();
    expect(Text::requiredYears('We need 5+ years of professional experience in PHP'))->toBe(5)->and(Text::requiredYears('Experience: at least 3 years'))->toBe(3)->and(Text::requiredYears('No numbers here'))->toBeNull();
});

it('scores a strong match high with matching and missing skills, strengths, weaknesses and an explanation', function () {
    $u = makeUser(); candidateWithCv($u);
    $r = sc($u, mj(['title' => 'Senior Backend Developer', 'description' => 'PHP, Laravel, MySQL, Kubernetes and AWS. 3+ years of experience.']));
    expect($r['score'])->toBeGreaterThan(65)->and($r['matching_skills'])->toBe(['php', 'laravel', 'mysql'])->and($r['missing_skills'])->toBe(['kubernetes', 'aws'])
        ->and($r['strengths'])->not->toBeEmpty()->and($r['weaknesses'])->not->toBeEmpty()->and($r['explanation'])->toContain('Score '.$r['score']);
    $bad = sc($u, mj(['title' => 'Marketing Intern', 'country' => 'Germany', 'location' => 'Berlin, Germany', 'description' => 'SEO, Photoshop and Figma. 1 year of experience.']));
    expect($bad['score'])->toBeLessThan(30)->and($bad['score'])->toBeLessThan($r['score']);
});

it('leaves out criteria with no data instead of counting them as mismatches', function () {
    $u = makeUser(); candidateWithCv($u);
    $r = sc($u, mj(['title' => 'Developer', 'description' => 'Join us.', 'country' => null, 'location' => '', 'employment_type' => null]));
    expect($r['components']['skills']['score'])->toBeNull()->and($r['components']['salary']['score'])->toBeNull()->and($r['components']['employment_type']['score'])->toBeNull()
        ->and($r['components']['title']['score'])->toBeGreaterThan(0)->and($r['explanation'])->toContain('not enough data');
});

it('compares salary only with a stated period and currency, and never guesses', function () {
    $u = makeUser(); candidateWithCv($u, [], ['expected_salary' => 5000, 'salary_currency' => 'USD']);
    $u->candidateProfile->preferences()->updateOrCreate([], ['salary_floor_period' => 'month']);
    $m = function (array $o) { $j = mj($o); $j->forceFill(['salary_period' => 'month'])->saveQuietly(); return $j->fresh(); };
    expect(sc($u, $m(['salary_max' => 6000, 'salary_currency' => 'USD']))['components']['salary']['score'])->toBe(100)
        ->and(sc($u, $m(['salary_max' => 2500, 'salary_currency' => 'USD']))['components']['salary']['score'])->toBe(50)
        ->and(sc($u, $m(['salary_max' => 6000, 'salary_currency' => 'EUR']))['components']['salary']['score'])->toBeNull()
        ->and(sc($u, mj(['salary_max' => 6000, 'salary_currency' => 'USD']))['components']['salary']['score'])->toBeNull()   // job gives no period: not guessed
        ->and(sc($u, mj(['salary_max' => null]))['components']['salary']['score'])->toBeNull();
});

it('does not assume a remote job with no stated country is open to the candidate', function () {
    $u = makeUser(); candidateWithCv($u, [], ['relocation_preference' => 'no']);
    $same = sc($u, mj())['components']['location']['score'];
    $remoteUnknown = sc($u, mj(['workplace_type' => 'remote', 'country' => null]))['components']['location']['score'];
    $remoteUs = sc($u, mj(['workplace_type' => 'remote', 'country' => 'United States']))['components']['location']['score'];
    expect($same)->toBe(100)->and($remoteUnknown)->toBe(60)->and($remoteUs)->toBeLessThan(60);
    expect(sc($u, mj(['workplace_type' => 'remote', 'country' => null]))['weaknesses'])->toBeArray();
});

it('applies adjustable weights from system settings', function () {
    $u = makeUser(); candidateWithCv($u);
    $job = mj(['title' => 'Marketing Developer', 'description' => 'PHP, Laravel and MySQL. 3+ years of experience.']);
    $skillsOnly = Weights::DEFAULTS; foreach ($skillsOnly as $k => $_) { $skillsOnly[$k] = $k === 'skills' ? 100 : 0; }
    $titleOnly = array_map(fn () => 0, Weights::DEFAULTS); $titleOnly['title'] = 100;
    expect(sc($u, $job, $skillsOnly)['score'])->toBe(100)->and(sc($u, $job, $titleOnly)['score'])->toBeLessThan(100);
    Settings::set('match.weights', ['skills' => 90, 'experience' => 0, 'title' => 10, 'seniority' => 0, 'location' => 0, 'employment_type' => 0, 'salary' => 0]);
    expect(Weights::get()['skills'])->toBe(90.0)->and(Weights::get()['experience'])->toBe(0.0);
});

it('stores matches in MySQL, recomputes only when the CV, weights or jobs change, and isolates users', function () {
    $a = makeUser(); $b = makeUser(); candidateWithCv($a);
    $j1 = mj(['title' => 'Senior Backend Developer']); $j2 = mj(['title' => 'Pastry Chef', 'description' => 'Bake bread.']);
    expect(MatchService::recompute($a))->toBe(2)->and(JobMatch::where('user_id', $a->id)->count())->toBe(2)->and(JobMatch::where('user_id', $b->id)->count())->toBe(0);
    $first = JobMatch::where('user_id', $a->id)->where('job_id', $j1->id)->value('score');
    expect($first)->toBeGreaterThan(JobMatch::where('user_id', $a->id)->where('job_id', $j2->id)->value('score'));
    // nothing changed: ensureFresh does not dispatch work and recompute touches no rows
    expect(MatchService::recompute($a))->toBe(0);
    // a changed job is re-scored, others are left alone
    $this->travel(5)->seconds();   // timestamps have one-second precision
    $j2->update(['title' => 'Backend Developer PHP', 'description' => 'PHP Laravel']);
    expect(MatchService::recompute($a))->toBe(1);
    // a new job is picked up
    mj(); expect(MatchService::recompute($a))->toBe(1);
    // corrected CV data changes the candidate hash: full recompute
    Cv::where('user_id', $a->id)->first()->parsed->update(['data' => ['skills' => ['Pastry'], 'experience' => [], 'location' => 'Cairo, Egypt']]);
    expect(MatchService::recompute($a))->toBe(3);
    // weights change: full recompute
    Settings::set('match.weights', ['skills' => 1, 'experience' => 1, 'title' => 1, 'seniority' => 1, 'location' => 1, 'employment_type' => 1, 'salary' => 1]);
    expect(MatchService::recompute($a))->toBe(3);
    // expired jobs drop out
    $j1->update(['status' => 'expired']); MatchService::recompute($a);
    expect(JobMatch::where('user_id', $a->id)->where('job_id', $j1->id)->exists())->toBeFalse();
});

it('shows the match page with status, filters by score, shows only the user\'s matches, and asks for a CV when there is none', function () {
    $a = makeUser(); $b = makeUser();
    CandidateProfile::withTrashed()->where('user_id', $b->id)->forceDelete();
    Livewire::actingAs($b)->test(Matches::class)->assertSee('Upload a CV');
    candidateWithCv($a); mj(['title' => 'Senior Backend Developer']); mj(['title' => 'Pastry Chef', 'description' => 'Bake.']);
    $c = Livewire::actingAs($a)->test(Matches::class)->assertSee('Senior Backend Developer')->assertSee('Matching skills');
    $c->set('min', 60)->assertDontSee('Pastry Chef')->assertSee('Senior Backend Developer');
    Livewire::actingAs($b)->test(Matches::class)->assertDontSee('Senior Backend Developer');
});

it('keeps Gulf & Egypt Only on the match page strict about the country', function () {
    $a = makeUser(); candidateWithCv($a);
    mj(['title' => 'Backend Egypt']); mj(['title' => 'Backend Remote Worldwide', 'country' => null, 'workplace_type' => 'remote']); mj(['title' => 'Backend Berlin', 'country' => 'Germany']);
    Livewire::actingAs($a)->test(Matches::class)->set('gulf_only', true)->assertSee('Backend Egypt')->assertDontSee('Backend Remote Worldwide')->assertDontSee('Backend Berlin');
});

it('runs the recompute as a unique queue job', function () {
    $a = makeUser(); candidateWithCv($a); mj();
    (new RecomputeMatches($a->id))->handle();
    expect(JobMatch::where('user_id', $a->id)->count())->toBe(1);
    expect((new RecomputeMatches($a->id))->uniqueId())->toBe('matches-'.$a->id);
});

it('scores 3,700 jobs quickly and with MySQL queries only', function () {
    $a = makeUser(); candidateWithCv($a);
    $rows = [];
    foreach (range(1, 3700) as $i) {
        $rows[] = ['title' => ($i % 3 ? 'Backend Developer' : 'Sales Manager')." $i", 'normalized_title' => "t$i", 'company_name' => 'C'.($i % 50), 'location' => 'Cairo, Egypt', 'country' => 'Egypt', 'workplace_type' => 'onsite', 'application_url' => "https://e.test/$i",
            'description' => 'PHP Laravel MySQL docker. 3 years of experience.', 'fingerprint' => hash('sha256', "p$i"), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()];
    }
    foreach (array_chunk($rows, 500) as $ch) { DB::table('jobs')->insert($ch); }
    $t = microtime(true);
    expect(MatchService::recompute($a))->toBe(3700);
    $secs = microtime(true) - $t;
    fwrite(STDERR, sprintf("\n[perf] scored 3700 jobs in %.2fs\n", $secs));
    expect($secs)->toBeLessThan(30)->and(JobMatch::where('user_id', $a->id)->count())->toBe(3700);
    $t = microtime(true);
    $top = JobMatch::where('user_id', $a->id)->orderByDesc('score')->limit(20)->get();
    expect($top)->toHaveCount(20)->and(microtime(true) - $t)->toBeLessThan(1.0);
});

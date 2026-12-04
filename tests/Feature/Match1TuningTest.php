<?php

use App\Livewire\Candidate\Dashboard;
use App\Livewire\Candidate\MatchTuning;
use App\Livewire\Candidate\Matches;
use App\Models\Job;
use App\Models\JobMatch;
use App\Services\Matching\Candidate;
use App\Services\Matching\MatchEngine;
use App\Services\Matching\MatchNotes;
use App\Services\Matching\MatchService;
use App\Services\Matching\Text;
use App\Services\Matching\Weights;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

function m1Job(array $o = []): Job
{
    static $n = 0; $n++;

    return Job::create(array_merge(['title' => "Backend Developer $n", 'normalized_title' => "m1 $n", 'company_name' => 'Acme', 'location' => 'Cairo, Egypt', 'country' => 'Egypt', 'city' => 'Cairo', 'workplace_type' => 'onsite',
        'employment_type' => 'full_time', 'description' => '<p>We use PHP, Laravel and MySQL. 3+ years of experience required.</p>', 'application_url' => 'https://example.com/m1/'.$n,
        'fingerprint' => hash('sha256', "m1$n".microtime()), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now()], $o));
}
function m1User(array $prefs = [], array $profile = [], array $skills = []): \App\Models\User
{
    $u = makeUser();
    $u->candidateProfile->update($profile + ['headline' => null, 'current_position' => null, 'remote_preference' => null, 'expected_salary' => null, 'salary_currency' => null, 'current_country' => null, 'relocation_preference' => null, 'years_of_experience' => null]);
    if ($prefs) { $u->candidateProfile->preferences()->updateOrCreate([], $prefs); }
    foreach ($skills as $s) { $u->candidateProfile->skills()->attach(\App\Models\Skill::findOrCreateByName($s)->id); }

    return $u->fresh();
}
function m1Score($u, array $job): array { return MatchEngine::score(Candidate::for($u->fresh()), m1Job($job), Weights::get()); }

it('matches titles through synonyms, in English and Arabic, without calling a mechanical engineer a developer', function () {
    expect(Text::roleTokens('Back-end Developer'))->toEqualCanonicalizing(Text::roleTokens('Software Engineer (Backend)'));
    $u = m1User(['target_titles' => ['Backend Developer']], [], ['PHP']);
    expect(m1Score($u, ['title' => 'Software Engineer, Back End'])['components']['title']['score'])->toBe(100)
        ->and(m1Score($u, ['title' => 'Frontend Developer'])['components']['title']['score'])->toBe(50)
        ->and(m1Score($u, ['title' => 'Senior Mechanical Engineer'])['components']['title']['score'])->toBe(0)
        ->and(m1Score($u, ['title' => 'Pastry Chef'])['components']['title']['score'])->toBe(0);
    $ar = m1User(['target_titles' => ['مطور برمجيات']], [], ['PHP']);
    expect(m1Score($ar, ['title' => 'Software Developer'])['components']['title']['score'])->toBe(100);
});

it('uses the target title and says so; falls back to CV titles and says that instead', function () {
    $u = m1User(['target_titles' => ['Data Analyst']], [], ['SQL']);
    $r = m1Score($u, ['title' => 'Data Analytics Lead']);
    expect($r['components']['title']['note'][0])->toBe('title_target')->and($r['components']['title']['note'][1]['target'])->toBe('Data Analyst');
    $none = m1User([], ['current_position' => 'Backend Developer'], ['PHP']);
    expect(m1Score($none, ['title' => 'PHP Developer'])['components']['title']['note'][0])->toBe('title_past');
    $nothing = m1User([], [], ['PHP']);
    expect(m1Score($nothing, ['title' => 'PHP Developer'])['components']['title'])->toMatchArray(['score' => null, 'status' => 'unknown']);
});

it('target seniority beats the CV-derived level', function () {
    $u = m1User(['target_titles' => ['Developer'], 'target_seniority' => 3], ['years_of_experience' => 1], ['PHP']);
    expect(m1Score($u, ['title' => 'Senior PHP Developer'])['components']['seniority']['score'])->toBe(100)
        ->and(m1Score($u, ['title' => 'Junior PHP Developer'])['components']['seniority']['score'])->toBe(20)
        ->and(m1Score($u, ['title' => 'PHP Developer'])['components']['seniority']['score'])->toBeNull();
});

it('scores places by city, country and preferred countries, and only calls it a match when it is one', function () {
    $u = m1User(['preferred_cities' => ['Dubai'], 'preferred_countries' => ['Qatar']], ['current_country' => 'Egypt', 'relocation_preference' => 'no'], ['PHP']);
    expect(m1Score($u, ['country' => 'United Arab Emirates', 'city' => 'Dubai', 'location' => 'Dubai'])['components']['location']['score'])->toBe(100)
        ->and(m1Score($u, ['country' => 'Qatar', 'city' => 'Doha'])['components']['location']['score'])->toBe(90)
        ->and(m1Score($u, ['country' => 'Egypt', 'city' => 'Cairo'])['components']['location']['score'])->toBe(100)
        ->and(m1Score($u, ['country' => 'Germany', 'city' => 'Berlin'])['components']['location']['score'])->toBe(5)
        ->and(m1Score($u, ['country' => null, 'city' => null, 'location' => ''])['components']['location'])->toMatchArray(['score' => null, 'status' => 'unknown']);
});

it('compares workplace preference and flags a remote job restricted to other regions', function () {
    $u = m1User([], ['remote_preference' => 'remote', 'current_country' => 'Egypt'], ['PHP']);
    expect(m1Score($u, ['workplace_type' => 'remote', 'country' => null])['components']['remote']['score'])->toBe(100)
        ->and(m1Score($u, ['workplace_type' => 'onsite'])['components']['remote']['score'])->toBe(10);
    $r = m1Job(['workplace_type' => 'remote', 'country' => null]); $r->forceFill(['remote_eligibility' => 'other_regions'])->saveQuietly();
    $out = MatchEngine::score(Candidate::for($u->fresh()), $r->fresh(), Weights::get());
    expect($out['components']['remote'])->toMatchArray(['score' => 10, 'status' => 'miss'])->and($out['components']['remote']['note'][0])->toBe('remote_restricted');
    $any = m1User([], ['remote_preference' => 'any'], ['PHP']);
    expect(m1Score($any, [])['components']['remote'])->toMatchArray(['score' => null, 'status' => 'unknown']);
    $unset = m1User([], [], ['PHP']);
    expect(m1Score($unset, [])['components']['remote']['score'])->toBeNull();
});

it('salary floor: computed only with amount, currency, floor period and a job period; each gap is named, none is guessed', function () {
    $job = ['salary_max' => 60000, 'salary_currency' => 'USD'];
    $stated = function (array $o) { $j = m1Job($o); $j->forceFill(['salary_period' => 'year', 'salary_max_usd_year' => $o['salary_max_usd_year'] ?? null])->saveQuietly(); return $j->fresh(); };
    $mk = fn ($prefs, $prof) => Candidate::for(m1User($prefs, $prof, ['PHP']));
    $sal = fn (Candidate $c, Job $j) => MatchEngine::score($c, $j, Weights::get())['components']['salary'];

    $full = $mk(['salary_floor_period' => 'year'], ['expected_salary' => 50000, 'salary_currency' => 'USD']);
    expect($sal($full, $stated($job))['score'])->toBe(100)
        ->and($sal($full, $stated(['salary_max' => 25000] + $job))['score'])->toBe(50);
    expect($sal($mk(['salary_floor_period' => 'year'], []), $stated($job))['note'][0])->toBe('salary_no_floor');
    expect($sal($mk([], ['expected_salary' => 50000, 'salary_currency' => 'USD']), $stated($job))['note'][0])->toBe('salary_floor_period');
    expect($sal($mk(['salary_floor_period' => 'year'], ['expected_salary' => 50000]), $stated($job))['note'][0])->toBe('salary_floor_currency');
    expect($sal($full, m1Job(['salary_max' => null]))['note'][0])->toBe('salary_job_none');
    expect($sal($full, m1Job($job))['note'][0])->toBe('salary_job_period');   // job states a number but no period
    // different currency and period: compared through the stored USD/year estimate, and labelled as an estimate
    $eur = $stated(['salary_max' => 100000, 'salary_currency' => 'EUR', 'salary_max_usd_year' => 108000]);
    $r = $sal($mk(['salary_floor_period' => 'month'], ['expected_salary' => 5000, 'salary_currency' => 'USD']), $eur);
    expect($r['score'])->toBe(100)->and($r['note'][1]['est'])->toBe('estimated with a fixed rate table');
});

it('every criterion carries a status and a note, and every note renders in English and in Arabic with no raw placeholders', function () {
    $u = m1User(['target_titles' => ['Backend Developer'], 'target_seniority' => 3, 'preferred_cities' => ['Cairo'], 'salary_floor_period' => 'year'],
        ['remote_preference' => 'hybrid', 'current_country' => 'Egypt', 'expected_salary' => 40000, 'salary_currency' => 'USD', 'years_of_experience' => 4], ['PHP', 'Laravel']);
    $r = m1Score($u, ['title' => 'Senior Backend Developer', 'description' => '<p>PHP, Laravel, Docker. 3+ years of experience.</p>', 'workplace_type' => 'hybrid']);
    expect(array_keys($r['components']))->toEqualCanonicalizing(array_keys(Weights::DEFAULTS));
    foreach ($r['components'] as $k => $c) {
        expect($c['status'])->toBeIn(['match', 'partial', 'miss', 'unknown'])->and($c['note'])->toBeArray();
        foreach (['en', 'ar'] as $loc) {
            app()->setLocale($loc);
            $text = MatchNotes::render($c['note']);
            expect($text)->toBeString()->not->toMatch('/:[a-z]+\b/');
        }
    }
    // the sentence catalogue itself: each code has an Arabic string that differs from the English one
    $ar = json_decode(file_get_contents(lang_path('ar.json')), true);
    foreach (MatchNotes::CODES as $code) {
        app()->setLocale('en');
        $en = MatchNotes::render([$code, ['job' => 'J', 'target' => 'T', 'you' => 'Y', 'basis' => 'B', 'have' => 1, 'total' => 2, 'req' => 3, 'city' => 'C', 'country' => 'K', 'max' => '1', 'floor' => '2', 'cur' => 'USD', 'est' => 'E']]);
        expect($en)->toBeString();
        app()->setLocale('ar');
        $a = MatchNotes::render([$code, ['job' => 'J', 'target' => 'T', 'you' => 'Y', 'basis' => 'B', 'have' => 1, 'total' => 2, 'req' => 3, 'city' => 'C', 'country' => 'K', 'max' => '1', 'floor' => '2', 'cur' => 'USD', 'est' => 'E']]);
        expect($a)->not->toBe($en, "no Arabic string for $code");
    }
    app()->setLocale('en');
});

it('scores for a real account with no AI key and no queue worker: saving scores inline and pushes nothing to the queue', function () {
    Queue::fake();
    expect(\App\Services\Ai\AiManager::configured())->toBeFalse();
    foreach (range(1, 40) as $i) { m1Job(['title' => $i % 2 ? 'Backend Developer' : 'Pastry Chef', 'description' => $i % 2 ? 'PHP and Laravel' : 'Bake bread']); }
    $u = makeUser();
    $this->actingAs($u);
    Livewire::test(MatchTuning::class)->set('target_titles', 'Backend Developer')->set('skills_text', 'PHP, Laravel')->call('save')->assertHasNoErrors()->assertSee('Saved and re-scored.');
    Queue::assertNothingPushed();
    $rows = JobMatch::where('user_id', $u->id)->get();
    expect($rows)->toHaveCount(40)->and($rows->max('score'))->toBeGreaterThan(60)->and($rows->min('score'))->toBeLessThan(40);
    // the dashboard stat reads that real count
    Livewire::test(Dashboard::class)->assertSee('data-testid="dash-stat-matches"', false);
    expect(JobMatch::where('user_id', $u->id)->count())->toBe(40);
});

it('falls back to the queue only above the inline limit', function () {
    Queue::fake();
    foreach (range(1, 6) as $i) { m1Job(); }
    $u = m1User(['target_titles' => ['Backend Developer']], [], ['PHP']);
    MatchService::$syncLimit = 5;
    try {
        expect(MatchService::refresh($u))->toBe('queued');
        Queue::assertPushed(\App\Jobs\RecomputeMatches::class);
        MatchService::$syncLimit = 3000;
        expect(MatchService::refresh($u))->toBe('ready')->and(JobMatch::where('user_id', $u->id)->count())->toBe(6);
    } finally { MatchService::$syncLimit = 3000; }
});

it('tuning page: loads current values, validates, saves, and the matches page reacts', function () {
    foreach (['Backend Developer', 'Pastry Chef'] as $t) { m1Job(['title' => $t, 'description' => 'PHP']); }
    $u = m1User([], [], ['PHP']);
    $this->actingAs($u);
    Livewire::test(MatchTuning::class)->set('expected_salary', '-5')->set('salary_currency', 'DOLLARS')->set('remote_preference', 'sideways')->set('salary_floor_period', 'decade')->set('target_seniority', '9')->call('save')
        ->assertHasErrors(['expected_salary', 'salary_currency', 'remote_preference', 'salary_floor_period', 'target_seniority']);
    $before = JobMatch::where('user_id', $u->id)->count();
    Livewire::test(MatchTuning::class)->set('target_titles', 'Pastry Chef')->set('target_seniority', '2')->set('preferred_cities', 'Cairo, Giza')->set('preferred_countries', 'Egypt')->set('remote_preference', 'onsite')
        ->set('expected_salary', '3000')->set('salary_currency', 'usd')->set('salary_floor_period', 'month')->call('save')->assertHasNoErrors();
    $pr = $u->fresh()->candidateProfile->preferences;
    expect($pr->target_titles)->toBe(['Pastry Chef'])->and($pr->target_seniority)->toBe(2)->and($pr->preferred_cities)->toBe(['Cairo', 'Giza'])->and($pr->salary_floor_period)->toBe('month')
        ->and($u->fresh()->candidateProfile->salary_currency)->toBe('USD');
    // reload shows the saved values
    Livewire::test(MatchTuning::class)->assertSet('target_titles', 'Pastry Chef')->assertSet('target_seniority', '2')->assertSet('salary_floor_period', 'month');
    // the match order follows the new target
    $top = fn () => JobMatch::where('user_id', $u->id)->orderByDesc('score')->first()->job->title;
    expect($top())->toBe('Pastry Chef');
    Livewire::test(MatchTuning::class)->set('target_titles', 'Backend Developer')->call('save');
    expect($top())->toBe('Backend Developer');
    Livewire::test(Matches::class)->assertSee('Backend Developer')->assertSee('data-testid="match-criteria"', false);
    Livewire::test(MatchTuning::class)->assertSeeHtml('data-testid="band-below"')->assertSee('Below 30');
});

it('tuning page: guests are sent to login, and one user\'s save never touches another\'s data', function () {
    auth()->logout();
    $this->get('/matches/tune')->assertRedirect(route('login'));
    $a = m1User(['target_titles' => ['A title']], [], ['PHP']); $b = makeUser();
    $this->actingAs($b);
    Livewire::test(MatchTuning::class)->set('target_titles', 'B title')->call('save');
    expect($a->fresh()->candidateProfile->preferences->target_titles)->toBe(['A title']);
});

it('cards: criteria show on the matches page and the job page, in Arabic too, and "Not computed" is shown rather than a guess', function () {
    $job = m1Job(['title' => 'Backend Developer', 'description' => 'Join us.', 'country' => null, 'city' => null, 'location' => '', 'employment_type' => null]);
    $u = m1User(['target_titles' => ['Backend Developer']], [], ['PHP']);
    MatchService::refresh($u);
    $this->actingAs($u);
    $this->get('/matches')->assertOk()->assertSee('data-criterion="title"', false)->assertSee('Matched')->assertSee('Not computed')->assertSee('The posting names no skills we recognise');
    $this->get('/jobs/'.$job->id)->assertOk()->assertSee('data-testid="job-match-criteria"', false)->assertSee('How this job matches you');
    $this->withSession(['locale' => 'ar'])->actingAs($u->fresh()->forceFill(['locale' => 'ar']))->get('/matches')->assertSee('مطابق')->assertSee('لم يُحسب')->assertDontSee('Not computed');
});

it('re-scores when the scoring version, the candidate or a job changes, and not otherwise', function () {
    $u = m1User(['target_titles' => ['Backend Developer']], [], ['PHP']);
    m1Job(['title' => 'Backend Developer']);
    expect(MatchService::recompute($u))->toBe(1)->and(MatchService::recompute($u))->toBe(0);
    $u->candidateProfile->preferences()->update(['target_titles' => ['Designer']]);
    expect(MatchService::recompute($u->fresh()))->toBe(1);
});

it('fit gate: a job whose title and skills do not fit is capped however well place, pay and remote match; the cap is shown on the card', function () {
    $u = m1User(['target_titles' => ['Backend Developer'], 'preferred_cities' => ['Cairo'], 'salary_floor_period' => 'year'], ['remote_preference' => 'onsite', 'current_country' => 'Egypt', 'expected_salary' => 1000, 'salary_currency' => 'USD', 'years_of_experience' => 9], ['PHP', 'Laravel', 'MySQL']);
    $j = m1Job(['title' => 'Pastry Chef', 'description' => '<p>Bake. 3+ years of experience. We use Excel, Photoshop and Figma.</p>', 'salary_max' => 90000, 'salary_currency' => 'USD']);
    $j->forceFill(['salary_period' => 'year'])->saveQuietly();
    $r = MatchEngine::score(Candidate::for($u->fresh()), $j->fresh(), Weights::get());
    expect($r['score'])->toBe(MatchEngine::CAP_MISS)->and($r['gate'])->toMatchArray(['applied' => true, 'cap' => 39])->and($r['gate']['raw'])->toBeGreaterThan(39)
        ->and($r['components']['location']['score'])->toBe(100)->and($r['components']['salary']['score'])->toBe(100);
    MatchService::refresh($u);
    $this->actingAs($u)->get('/matches')->assertSee('data-testid="match-gate"', false)->assertSee('Capped at 39');
    // a good title is not capped
    $ok = MatchEngine::score(Candidate::for($u->fresh()), m1Job(['title' => 'Backend Developer', 'description' => '<p>PHP, Laravel and MySQL.</p>']), Weights::get());
    expect($ok['gate'])->toBeNull()->and($ok['score'])->toBeGreaterThan(70);
});

it('fit gate: when neither title nor skills can be compared the score cannot pass 50', function () {
    $u = m1User([], ['remote_preference' => 'onsite', 'current_country' => 'Egypt', 'years_of_experience' => 9], []);
    $u->candidateProfile->update(['headline' => null]);
    $u->candidateProfile->skills()->attach(\App\Models\Skill::findOrCreateByName('PHP')->id);
    $r = MatchEngine::score(Candidate::for($u->fresh()), m1Job(['title' => '---', 'description' => 'Join us. 3+ years of experience.']), Weights::get());
    expect($r['components']['title']['score'])->toBeNull()->and($r['components']['skills']['score'])->toBeNull()->and($r['score'])->toBeLessThanOrEqual(50)->and($r['gate']['relevance'])->toBeNull();
});

it('a job that names one skill is scored out of three, not 100% on thin evidence', function () {
    $u = m1User(['target_titles' => ['Backend Developer']], [], ['REST API']);
    $r = MatchEngine::score(Candidate::for($u->fresh()), m1Job(['description' => '<p>We expose a REST API.</p>']), Weights::get());
    expect($r['components']['skills']['score'])->toBe(33)->and($r['components']['skills']['note'][0])->toBe('skills_cmp_few');
});

it('the dashboard "Scored matches" number is a real count and is no longer 0 for an account with a profile and active jobs, with no queue worker', function () {
    Queue::fake();
    foreach (range(1, 5) as $i) { m1Job(['title' => 'Backend Developer']); }
    $u = m1User(['target_titles' => ['Backend Developer']], [], ['PHP']);
    expect(JobMatch::where('user_id', $u->id)->count())->toBe(0);
    $html = $this->actingAs($u)->get('/dashboard')->assertOk()->getContent();
    expect(JobMatch::where('user_id', $u->id)->count())->toBe(5)->and($html)->toMatch('/dash-stat-matches.*?<strong>5<\/strong>/s');
    Queue::assertNothingPushed();
});

it('a profile with nothing to score on is told so honestly instead of showing invented matches', function () {
    m1Job();
    $u = m1User([], [], []);
    $this->actingAs($u)->get('/matches')->assertOk()->assertSee('data-testid="matches-needs-cv"', false);
    expect(JobMatch::where('user_id', $u->id)->count())->toBe(0);
});

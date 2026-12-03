<?php

use App\Livewire\Admin\Credentials;
use App\Livewire\Candidate\JobDetail;
use App\Livewire\Candidate\Jobs;
use App\Livewire\Settings\Privacy;
use App\Models\Job;
use App\Models\JobUserState;
use App\Models\Source;
use App\Models\SourceJobRecord;
use App\Services\Jobs\HtmlSanitizer;
use App\Services\Jobs\JobSearch;
use App\Services\Sources\SourceCredentials;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function mkjob(array $o = []): Job
{
    static $n = 0;
    $n++;
    $j = Job::create(array_merge([
        'title' => "Job $n", 'normalized_title' => "job $n", 'company_name' => 'Acme', 'location' => 'Cairo, Egypt', 'country' => 'Egypt', 'city' => 'Cairo',
        'workplace_type' => 'onsite', 'employment_type' => 'full_time', 'experience_level' => null, 'application_url' => 'https://example.com/'.$n,
        'fingerprint' => hash('sha256', "fp$n".microtime()), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now()->subDays($n),
    ], $o));
    $src = Source::firstOrCreate(['key' => 'remotive'], ['name' => 'Remotive', 'status' => 'working', 'attribution_text' => 'Source: Remotive (remotive.com)']);
    SourceJobRecord::create(['job_id' => $j->id, 'source_id' => $src->id, 'external_id' => "e$n", 'original_url' => "https://remotive.com/j/$n", 'application_url' => "https://remotive.com/j/$n", 'first_seen_at' => now(), 'last_seen_at' => now()]);

    return $j;
}
function titles(array $f): array { return JobSearch::query($f)->pluck('title')->all(); }

it('filters by country, city, remote, type, level, company and salary', function () {
    mkjob(['title' => 'A', 'country' => 'Egypt', 'city' => 'Cairo']);
    mkjob(['title' => 'B', 'country' => 'United Arab Emirates', 'city' => 'Dubai', 'workplace_type' => 'remote', 'employment_type' => 'contract', 'experience_level' => 'senior', 'salary_min' => 5000, 'salary_max' => 9000, 'company_name' => 'Zed Corp']);
    mkjob(['title' => 'C', 'country' => 'United Arab Emirates', 'city' => 'Abu Dhabi', 'experience_level' => 'junior', 'salary_max' => 2000]);
    expect(titles(['country' => 'Egypt']))->toBe(['A'])
        ->and(titles(['country' => 'United Arab Emirates', 'city' => 'Dubai']))->toBe(['B'])
        ->and(titles(['remote' => '1']))->toBe(['B'])
        ->and(titles(['employment_type' => 'contract']))->toBe(['B'])
        ->and(titles(['experience_level' => 'junior']))->toBe(['C'])
        ->and(titles(['company' => 'zed']))->toBe(['B'])
        ->and(titles(['salary_min' => '4000']))->toBe(['B'])
        ->and(titles(['salary_min' => '1000']))->toHaveCount(2)
        ->and(titles(['country' => 'Egypt', 'remote' => '1']))->toBe([]);
});

it('filters by source and shows a multi-source job once', function () {
    $j = mkjob(['title' => 'Merged']);
    $ok = Source::create(['key' => 'remoteok', 'name' => 'Remote OK', 'status' => 'working', 'attribution_text' => 'Source: Remote OK (remoteok.com)']);
    SourceJobRecord::create(['job_id' => $j->id, 'source_id' => $ok->id, 'external_id' => 'x', 'original_url' => 'https://remoteok.com/x', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    mkjob(['title' => 'Only Remotive']);
    expect(titles(['source' => (string) $ok->id]))->toBe(['Merged'])->and(titles([]))->toHaveCount(2)->and(titles([]))->toContain('Merged');
    expect(JobSearch::query([])->get()->where('id', $j->id))->toHaveCount(1);
});

it('sorts newest, oldest, salary and company and ignores unknown sort values', function () {
    mkjob(['title' => 'Old', 'published_at' => now()->subDays(30), 'salary_max' => 100, 'company_name' => 'Bee']);
    mkjob(['title' => 'New', 'published_at' => now()->subDay(), 'salary_max' => 900, 'company_name' => 'Cee']);
    mkjob(['title' => 'Mid', 'published_at' => now()->subDays(10), 'salary_max' => null, 'company_name' => 'Aye']);
    expect(titles(['sort' => 'newest']))->toBe(['New', 'Mid', 'Old'])->and(titles(['sort' => 'oldest']))->toBe(['Old', 'Mid', 'New'])
        ->and(titles(['sort' => 'salary_high']))->toBe(['New', 'Old', 'Mid'])->and(titles(['sort' => 'company']))->toBe(['Mid', 'Old', 'New'])
        ->and(titles(['sort' => 'drop table jobs']))->toBe(['New', 'Mid', 'Old']);
});

it('excludes expired jobs and handles LIKE wildcards and injection-looking input safely', function () {
    mkjob(['title' => 'Live']);
    mkjob(['title' => 'Gone', 'status' => 'expired']);
    mkjob(['title' => '100% Remote Dev']);
    expect(titles([]))->not->toContain('Gone')->and(titles(['q' => '%']))->toBe(['100% Remote Dev'])
        ->and(titles(['company' => "'; DROP TABLE jobs;--"]))->toBe([])->and(Job::count())->toBe(3);
});

it('paginates 20 per page without repeats and keeps filters across pages', function () {
    foreach (range(1, 45) as $i) { mkjob(['title' => sprintf('P%02d', $i), 'published_at' => now()->subMinutes($i)]); }
    $c = Livewire::actingAs(makeUser())->test(Jobs::class);
    $p1 = JobSearch::query([])->paginate(20, ['*'], 'page', 1)->pluck('id');
    $p2 = JobSearch::query([])->paginate(20, ['*'], 'page', 2)->pluck('id');
    $p3 = JobSearch::query([])->paginate(20, ['*'], 'page', 3)->pluck('id');
    expect($p1)->toHaveCount(20)->and($p3)->toHaveCount(5)->and($p1->merge($p2)->merge($p3)->unique())->toHaveCount(45);
    $c->assertSee('45 jobs')->set('country', 'Egypt')->assertSee('45 jobs')->set('country', 'Nowhere')->assertSee('0 jobs');
});

it('searches title and description with MySQL full-text on committed data and matches prefixes', function () {
    DB::commit(); // InnoDB full-text only sees committed rows
    try {
        mkjob(['title' => 'Laravel Backend Engineer', 'description' => 'Build APIs with PHP']);
        mkjob(['title' => 'Designer', 'description' => 'Figma and branding, some Laravel exposure']);
        mkjob(['title' => 'Accountant', 'description' => 'Books']);
        DB::commit();
        expect(titles(['q' => 'laravel']))->toHaveCount(2)->and(titles(['q' => 'backend']))->toBe(['Laravel Backend Engineer'])
            ->and(titles(['q' => 'larav']))->toHaveCount(2)->and(titles(['q' => 'laravel branding']))->toBe(['Designer'])
            ->and(titles(['q' => 'Acme']))->toHaveCount(3)->and(titles(['q' => 'zzzzzz']))->toBe([]);
        expect(titles(['q' => 'laravel', 'sort' => 'relevance']))->toHaveCount(2);
    } finally {
        DB::table('source_job_records')->delete(); DB::table('jobs')->delete(); DB::table('sources')->delete();
    }
});

it('has the indexes the search relies on', function () {
    $idx = collect(DB::select("SELECT DISTINCT index_name n FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'jobs'"))->pluck('n')->all();
    foreach (['jobs_status_published_idx', 'jobs_status_country_published_idx', 'jobs_city_index', 'jobs_workplace_type_index', 'jobs_employment_type_index', 'jobs_experience_level_index', 'jobs_salary_max_index', 'jobs_title_description_fulltext'] as $i) {
        expect($idx)->toContain($i);
    }
});

it('uses an index for the default newest-first listing', function () {
    $plan = DB::select("EXPLAIN SELECT id FROM jobs WHERE status = 'active' ORDER BY published_at DESC LIMIT 20");
    expect($plan[0]->key)->not->toBeNull();
});

it('keeps saved, favorite and applied state per candidate and never shares it', function () {
    $j = mkjob(['title' => 'Mine']);
    $a = makeUser(); $b = makeUser();
    $c = Livewire::actingAs($a)->test(Jobs::class);
    $c->call('toggle', $j->id, 'saved')->call('toggle', $j->id, 'favorite')->call('toggle', $j->id, 'applied');
    $s = JobUserState::where('user_id', $a->id)->first();
    expect($s->saved)->toBeTrue()->and($s->favorite)->toBeTrue()->and($s->applied_at)->not->toBeNull();
    expect(JobUserState::where('user_id', $b->id)->count())->toBe(0);
    Livewire::actingAs($b)->test(Jobs::class)->set('view', 'saved')->assertDontSee('Mine')->set('view', 'all')->assertSee('Mine');
    Livewire::actingAs($a)->test(Jobs::class)->set('view', 'saved')->assertSee('Mine')->set('view', 'favorites')->assertSee('Mine')->set('view', 'applied')->assertSee('Mine');
    $c->call('toggle', $j->id, 'applied');
    expect(JobUserState::where('user_id', $a->id)->first()->applied_at)->toBeNull();
    Livewire::actingAs($a)->test(Jobs::class)->set('view', 'applied')->assertDontSee('Mine');
});

it('rejects unknown state actions and unknown jobs', function () {
    $j = mkjob();
    Livewire::actingAs(makeUser())->test(Jobs::class)->call('toggle', $j->id, 'admin')->assertStatus(422);
    Livewire::actingAs(makeUser())->test(Jobs::class)->call('toggle', 999999, 'saved')->assertStatus(404);
});

it('shows the full detail page with sources, dates and original links, and sanitises the description', function () {
    $j = mkjob(['title' => 'Detail Job', 'description' => '<p onclick="x()">Hello <b>world</b></p><script>alert(1)</script><a href="javascript:alert(2)">bad</a><img src=x onerror=alert(3)>', 'published_at' => '2026-11-20 10:00:00']);
    $ok = Source::create(['key' => 'remoteok', 'name' => 'Remote OK', 'status' => 'working', 'attribution_text' => 'Source: Remote OK (remoteok.com)']);
    SourceJobRecord::create(['job_id' => $j->id, 'source_id' => $ok->id, 'external_id' => 'x', 'original_url' => 'https://remoteok.com/x', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    $this->actingAs(makeUser())->get(route('jobs.show', $j))->assertOk()
        ->assertSee('Detail Job')->assertSee('Nov 20, 2026')->assertSee('Source: Remotive (remotive.com)')->assertSee('Source: Remote OK (remoteok.com)')
        ->assertSee('https://remotive.com/j/', false)->assertSee('https://remoteok.com/x', false)->assertSee('Listed by 2 sources and shown once.')
        ->assertSee('<b>world</b>', false)->assertDontSee('alert(1)', false)->assertDontSee('alert(2)', false)->assertDontSee('alert(3)', false)->assertDontSee('onclick', false)->assertDontSee('javascript:', false)->assertDontSee('onerror', false);
    expect(HtmlSanitizer::clean('<iframe src=x></iframe><style>a{}</style>ok'))->toBe('ok');
});

it('shows an expired note on the detail page and requires login', function () {
    $j = mkjob(['status' => 'expired']);
    $this->get(route('jobs.show', $j))->assertRedirect('/login');
    Livewire::actingAs(makeUser())->test(JobDetail::class, ['job' => $j])->assertSee('no longer listed');
});

it('includes job states in the personal data export and deletes them with the account', function () {
    $j = mkjob();
    $u = makeUser();
    JobUserState::create(['user_id' => $u->id, 'job_id' => $j->id, 'saved' => true]);
    expect(Privacy::exportFor($u)['job_states'])->toHaveCount(1);
    $u->forceDelete();
    expect(JobUserState::count())->toBe(0)->and(Job::count())->toBe(1);
});

it('stores provider keys encrypted, never displays them, requires the admin password and audits names only', function () {
    $admin = makeUser('super_admin', ['password' => bcrypt('Admin-pass-123')]);
    $c = Livewire::actingAs($admin)->test(Credentials::class);
    $c->set('values.jooble.key', 'SECRET-JOOBLE-VALUE-1')->set('password', 'wrong')->call('save', 'jooble')->assertSee('password is required');
    expect(DB::table('source_credentials')->count())->toBe(0);
    $c->set('values.jooble.key', 'SECRET-JOOBLE-VALUE-1')->set('password', 'Admin-pass-123')->call('save', 'jooble')->assertSee('saved (encrypted)')
        ->assertDontSee('SECRET-JOOBLE-VALUE-1')->assertSet('values', [])->assertSet('password', '');
    $raw = DB::table('source_credentials')->first();
    expect($raw->value)->not->toContain('SECRET-JOOBLE')->and(SourceCredentials::get('jooble', 'key'))->toBe('SECRET-JOOBLE-VALUE-1')->and(SourceCredentials::complete('jooble'))->toBeTrue();
    $c->assertSee('configured')->assertDontSee('SECRET-JOOBLE-VALUE-1');
    expect(json_encode(DB::table('audit_logs')->get()))->not->toContain('SECRET-JOOBLE');
    expect(DB::table('audit_logs')->where('action', 'source.credentials_updated')->count())->toBe(1);
    $this->actingAs($admin)->get('/admin/credentials')->assertOk()->assertDontSee('SECRET-JOOBLE-VALUE-1');
    // the key alone does not enable anything
    expect(Source::where('enabled', true)->count())->toBe(0);
    $c->set('password', 'Admin-pass-123')->call('remove', 'jooble');
    expect(DB::table('source_credentials')->count())->toBe(0);
});

it('lets only staff with sources.manage open the credentials page', function () {
    Livewire::actingAs(makeUser('candidate'))->test(Credentials::class)->assertForbidden();
});

it('USAJOBS needs both key and email before it counts as configured', function () {
    $admin = makeUser('super_admin');
    SourceCredentials::set('usajobs', 'key', 'k', $admin->id);
    expect(SourceCredentials::complete('usajobs'))->toBeFalse();
    SourceCredentials::set('usajobs', 'email', 'e@example.test', $admin->id);
    expect(SourceCredentials::complete('usajobs'))->toBeTrue()->and(\App\Services\Sources\Adapters\UsaJobsAdapter::configured())->toBeTrue();
});

it('Gulf & Egypt Only keeps the 7 countries and confirmed-eligibility remote jobs, hides unknown and other, deletes nothing', function () {
    foreach (['Egypt', 'Saudi Arabia', 'United Arab Emirates', 'Oman', 'Qatar', 'Kuwait', 'Bahrain'] as $c) { mkjob(['title' => "G $c", 'country' => $c]); }
    mkjob(['title' => 'Remote UAE', 'country' => 'United Arab Emirates', 'location' => 'Remote - UAE', 'description' => '<p>This role is remote within the UAE.</p>', 'workplace_type' => 'remote']);
    mkjob(['title' => 'Remote worldwide', 'country' => null, 'city' => null, 'location' => 'Worldwide', 'workplace_type' => 'remote']);
    mkjob(['title' => 'Remote US', 'country' => 'United States', 'city' => null, 'workplace_type' => 'remote']);
    mkjob(['title' => 'Unknown place', 'company_name' => 'Nowhere Co', 'country' => null, 'city' => null, 'location' => '']);
    mkjob(['title' => 'Berlin', 'country' => 'Germany', 'city' => 'Berlin']);
    $all = titles([]);
    $gulf = titles(['gulf_only' => '1']);
    expect($all)->toHaveCount(12)->and($gulf)->toHaveCount(8)
        ->and($gulf)->toContain('Remote UAE')
        ->not->toContain('Remote worldwide')->not->toContain('Remote US')->not->toContain('Unknown place')->not->toContain('Berlin')
        ->and(titles(['gulf_only' => '1', 'remote' => '1']))->toBe(['Remote UAE'])
        ->and(titles(['gulf_only' => '0']))->toHaveCount(12)
        ->and(titles(['company' => 'Nowhere']))->toBe(['Unknown place'])   // still searchable in All Jobs
        ->and(Job::count())->toBe(12);
    Livewire::actingAs(\App\Models\User::factory()->create())->test(Jobs::class)->assertSet('gulf_only', false);
});

it('uses an index for the Gulf & Egypt Only query', function () {
    $sql = JobSearch::query(['gulf_only' => '1'])->toSql();
    $plan = collect(DB::select('EXPLAIN '.$sql, JobSearch::query(['gulf_only' => '1'])->getBindings()))->first();
    expect($plan->key)->not->toBeNull()->and($plan->type)->not->toBe('ALL');
});

it('reads the country from remote-style location text but never invents one', function () {
    $p = fn ($l) => \App\Services\Sources\Enricher::place($l)['country'];
    expect($p('Remote - Saudi Arabia'))->toBe('Saudi Arabia')->and($p('Saudi Arabia (Remote)'))->toBe('Saudi Arabia')
        ->and($p('Remote, Egypt'))->toBe('Egypt')->and($p('Remote'))->toBeNull()->and($p('Worldwide'))->toBeNull()->and($p('Remote - EMEA'))->toBeNull();
});

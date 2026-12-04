<?php

namespace App\Console\Commands;

use App\Models\Source;
use App\Models\User;
use App\Services\Sources\Adapters\RemoteOkAdapter;
use App\Services\Sources\Adapters\RemotiveAdapter;
use App\Services\Sources\SourceRunner;
use App\Console\Concerns\TestDatabaseOnly;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Fixture data for browser tests. Refuses to run anywhere except the isolated test database. */
class E2eSeed extends Command
{
    use TestDatabaseOnly;

    protected $signature = 'e2e:seed {--real : also copy real imported jobs from the dev database (read-only) for screenshots}';
    protected $description = 'Reset the TEST database and load fixture jobs for browser E2E tests (never touches jobhunter)';

    public function handle(): int
    {
        $this->assertTestDatabaseOnly();
        Artisan::call('migrate:fresh', ['--force' => true]);
        app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
        $this->call('db:seed', ['--class' => \Database\Seeders\SourceSeeder::class, '--force' => true]);
        // A readable fixture name, so screenshots of the real UI do not show factory-generated names.
        $u = User::factory()->create(['name' => 'Omar Hassan', 'email' => 'e2e-candidate@example.test', 'password' => bcrypt('E2e-fixture-pass-1')]);
        $u->assignRole('candidate');
        $u->profile()->create([]);
        \App\Models\CandidateProfile::factory()->create(['user_id' => $u->id]);

        $a = User::factory()->create(['name' => 'Nadia Khalil', 'email' => 'e2e-admin@example.test', 'password' => bcrypt('E2e-fixture-pass-1')]);
        $a->assignRole('super_admin');
        $a->profile()->create([]);

        Http::fake([
            'remotive.com/*' => Http::response(['jobs' => [
                ['id' => 5, 'url' => 'https://remotive.com/remote-jobs/e2e-5', 'title' => 'PHP Developer', 'company_name' => 'Brightwell Software', 'candidate_required_location' => 'Worldwide', 'publication_date' => '2026-11-30T10:00:00', 'salary' => '', 'description' => 'fixture'],
                ['id' => 6, 'url' => 'https://remotive.com/remote-jobs/e2e-6', 'title' => 'Designer', 'company_name' => 'Harbor Studio', 'candidate_required_location' => 'Europe', 'publication_date' => '2026-11-30T11:00:00', 'salary' => '', 'description' => 'fixture'],
            ]]),
            'remoteok.com/*' => Http::response([['legal' => 'x'], ['id' => '9', 'url' => 'https://remoteok.com/remote-jobs/e2e-9', 'position' => 'PHP Developer', 'company' => 'Brightwell Software', 'location' => 'Worldwide', 'epoch' => 1796037642, 'description' => 'fixture']]),
        ]);
        foreach (['remotive' => new RemotiveAdapter(), 'remoteok' => new RemoteOkAdapter()] as $k => $a) {
            $s = Source::where('key', $k)->first();
            $s->forceFill(['status' => 'working'])->save();
            app(SourceRunner::class)->run($s, $a, true);
        }
        // Phase 3 fixtures go through the real ingestor on a Greenhouse source row (fixture data, test DB only).
        $gh = Source::where('key', 'greenhouse')->first();
        $gh->forceFill(['status' => 'working'])->save();
        $ing = app(\App\Services\Sources\JobIngestor::class);
        $base = fn (int $i, array $o) => array_merge(['external_id' => 'fx'.$i, 'title' => 'Filler Role '.$i, 'company_name' => 'Filler Co', 'location' => 'Cairo, Egypt', 'workplace_type' => 'onsite',
            'employment_type' => 'full_time', 'description' => '<p>Filler description</p>', 'application_url' => 'https://boards.example.test/fx'.$i, 'original_url' => 'https://boards.example.test/fx'.$i,
            'published_at' => now()->subDays(2)->subMinutes($i)], $o);
        if (empty($skipNamedFixtures)) $ing->ingest($gh, $base(101, ['title' => 'Senior Laravel Engineer', 'company_name' => 'Marsa Payments', 'location' => 'Dubai, UAE', 'workplace_type' => 'remote', 'employment_type' => 'contract',
            'salary_min' => 8000, 'salary_max' => 12000, 'salary_currency' => 'USD', 'published_at' => now()->subHours(3),
            'description' => '<p onclick="window.__xss=1">Build <b>great</b> APIs.</p><script>window.__xss=1</script><img src=x onerror="window.__xss=1">']));
        if (empty($skipNamedFixtures)) $ing->ingest($gh, $base(102, ['title' => 'Junior Support Agent', 'company_name' => 'Delta Maritime', 'published_at' => now()->subHours(5)]));
        if (empty($skipNamedFixtures)) $ing->ingest($gh, $base(103, ['title' => 'Remote Saudi Analyst', 'company_name' => 'Najd Analytics', 'location' => 'Remote - Saudi Arabia', 'workplace_type' => 'remote', 'description' => '<p>Analyse data for our team. This role is remote within Saudi Arabia only.</p>', 'published_at' => now()->subHours(6)]));
        if (empty($skipNamedFixtures)) $ing->ingest($gh, $base(104, ['title' => 'Unknown Location Clerk', 'company_name' => 'Lantern Support', 'location' => '', 'workplace_type' => 'onsite', 'published_at' => now()->subHours(7)]));
        if (! $this->option('real')) {
            foreach (range(1, 24) as $i) { $ing->ingest($gh, $base($i, [])); }
        } else {
            $skipNamedFixtures = true;
        }

        // Phase D fixture: a pre-enriched company profile (fixture values, test DB only; no real API call is made in E2E).
        \App\Models\Company::where('normalized_name', 'marsa payments')->first()?->forceFill([
            'country' => 'United Arab Emirates', 'city' => 'Dubai', 'industry' => 'software industry', 'website' => 'https://marsa-payments.example',
            'description' => 'fixture software company', 'employee_count' => 250, 'founded_year' => 2018,
            'legal_name' => 'Marsa Payments LLC', 'entity_status' => 'ISSUED',
            'wikidata_qid' => 'Q100', 'wikidata_enriched_at' => now(), 'lei' => '529900T8BM49AURSDO55', 'gleif_enriched_at' => now(),
        ])->save();

        // Phase C2 fixture: one published company post, so the Posts tab shows a real row (test DB only).
        $gulfCompany = \App\Models\Company::where('normalized_name', 'marsa payments')->first();
        if ($gulfCompany && ! \App\Models\Post::companyPosts()->where('company_id', $gulfCompany->id)->exists()) {
            \App\Models\Post::create([
                'user_id' => $u->id, 'company_id' => $gulfCompany->id, 'visibility' => \App\Models\Post::PUBLIC,
                'body' => 'We are opening a second engineering hub in Cairo this spring.',
            ]);
        }

        // Phase MS1 fixture: one thread between the candidate and the Gulf company's employer (test DB only).
        $gulf = \App\Models\Company::where('normalized_name', 'marsa payments')->first();
        if ($gulf && ! \App\Models\Conversation::where('candidate_id', $u->id)->exists()) {
            $employerUser = User::where('email', 'e2e-admin@example.test')->first();
            $gulf->forceFill(['owner_user_id' => $employerUser->id])->save();
            $conv = \App\Services\Messaging\Messaging::start($u, $employerUser, $gulf->id);
            \App\Services\Messaging\Messaging::send($conv, $u, 'I applied for the backend role and would like to know the next step.');
            \App\Services\Messaging\Messaging::send($conv, $employerUser, 'Thanks - the hiring team reviews applications on Sundays.');
        }

        // Phase D2 fixtures: a discovered company with no jobs (independent company discovery) and a pending enrichment review.
        \App\Models\Company::create([
            'name' => 'Oasis Holding Group', 'normalized_name' => \App\Services\Sources\Normalizer::company('Oasis Holding Group'),
            'country' => 'Egypt', 'wikidata_qid' => 'Q999', 'wikidata_enriched_at' => now(),
            'discovery_source' => 'wikidata', 'discovered_at' => now(),
        ]);
        \App\Models\CompanyEnrichmentReview::create([
            'company_id' => \App\Models\Company::where('normalized_name', 'delta maritime')->first()?->id ?? \App\Models\Company::value('id'),
            'source' => 'wikidata', 'status' => 'pending', 'reason' => 'Several entities share this name and nothing distinguishes them (no website, no country).',
            'candidates' => [['qid' => 'Q111', 'label' => 'Delta Maritime (ship company)', 'country' => 'United Kingdom'], ['qid' => 'Q222', 'label' => 'Delta Maritime', 'country' => 'Egypt']],
        ]);

        // Phase I fixtures: plans catalogue, one pro subscription + one open invoice for the candidate (test DB only).
        $this->call('db:seed', ['--class' => \Database\Seeders\PlanSeeder::class, '--force' => true]);
        $proSub = \App\Services\Billing\Billing::assign($u, \App\Models\Plan::where('code', 'pro')->first(), \App\Models\User::where('email', 'e2e-admin@example.test')->value('id'));
        \App\Services\Billing\Billing::issueInvoice($proSub, 'E2E fixture invoice');

        // Phase J fixtures: one registry-imported company (no HTTP - direct importer call, test DB only).
        \App\Services\Companies\CompanyImporter::import(['legal_name' => 'Capitol Data Corp', 'entity_status' => 'active', 'country' => 'United States', 'city' => 'Austin', 'industry' => 'Software'], 'sec_edgar', 'sec_cik', '7777777');
        \App\Services\Companies\CompanyImporter::import(['legal_name' => 'Fjordline Shipping ASA', 'entity_status' => 'Active', 'country' => 'Norway', 'city' => 'Bergen', 'industry' => 'Shipping'], 'no_brreg', 'no_orgnr', '123456785');

        // Phase G fixtures: one pending queue job, one failed job, scheduler run history, AI usage, source health metrics (test DB only).
        \Illuminate\Support\Facades\DB::table('jobs_queue')->insert(['queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\FixtureQueuedJob']), 'attempts' => 0, 'created_at' => time() - 600, 'available_at' => time() + 3600]);   // future available_at: the E2E queue worker must not consume this fixture
        \Illuminate\Support\Facades\DB::table('failed_jobs')->insert(['uuid' => (string) \Illuminate\Support\Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => json_encode(['displayName' => 'App\\Jobs\\FixtureFailedJob']), 'exception' => 'RuntimeException: fixture failure for E2E', 'failed_at' => now()]);
        \App\Models\ScheduledTaskRun::create(['command' => 'jobs:expire', 'status' => 'finished', 'started_at' => now()->subMinutes(5), 'finished_at' => now()->subMinutes(5)->addMilliseconds(120), 'duration_ms' => 120, 'exit_code' => 0]);
        \App\Models\ScheduledTaskRun::create(['command' => 'sources:dispatch', 'status' => 'skipped', 'finished_at' => now()->subMinute()]);
        \Illuminate\Support\Facades\DB::table('ai_usage_logs')->insert(['feature' => 'check', 'provider' => 'gemini', 'outcome' => 'failed', 'error_kind' => 'rate_limited', 'attempt' => 1, 'fallback' => false, 'latency_ms' => 210, 'created_at' => now()->subHour()]);
        $src = \App\Models\Source::first();
        if ($src) { \Illuminate\Support\Facades\DB::table('source_health_metrics')->updateOrInsert(['source_id' => $src->id, 'day' => now()->toDateString()], ['runs' => 2, 'successes' => 2, 'failures' => 0, 'rate_limited' => 0, 'fetched' => 12, 'created' => 1, 'rejected' => 11, 'updated_at' => now()]); }

        if ($this->option('real')) {
            $this->copyRealJobs();
        }

        // Phase E fixture: one unread database notification for the candidate (mail goes to the log mailer in testing).
        $u->notify(new \App\Notifications\FollowUpDue([['title' => 'Senior Laravel Engineer', 'company' => 'Marsa Payments', 'next_action' => 'Send thank-you email', 'due' => '2026-12-01']]));

        // Phase F fixture: a real snapshot computed from the fixture jobs (no external calls).
        \App\Services\Market\MarketStats::snapshot();

        // Phase P3 fixtures: one published profile with every section filled, one private profile (test DB only).
        $cp = $u->candidateProfile;
        $cp->update([
            'full_name' => 'Omar Hassan', 'headline' => 'Backend engineer, Laravel and MySQL',
            'current_city' => 'Mansoura', 'current_country' => 'Egypt', 'years_of_experience' => 4,
            'portfolio_url' => 'https://example.test/portfolio', 'github_url' => 'https://github.com/example',
            'linkedin_url' => 'https://linkedin.com/in/example',
        ]);
        $cp->experiences()->create(['title' => 'Backend Developer', 'company' => 'Nile Robotics', 'location' => 'Cairo, Egypt',
            'start_date' => '2023-02-01', 'is_current' => true, 'description' => 'Laravel APIs, MySQL schema work, queue workers.']);
        $cp->experiences()->create(['title' => 'Junior Developer', 'company' => 'Delta Soft', 'location' => 'Mansoura, Egypt',
            'start_date' => '2021-06-01', 'end_date' => '2023-01-31', 'is_current' => false]);
        $cp->educations()->create(['institution' => 'Mansoura University', 'degree' => 'BSc', 'field_of_study' => 'Computer Science', 'start_year' => 2018, 'end_year' => 2022]);
        $cp->projects()->create(['name' => 'Global Job Hunter', 'url' => 'https://example.test/jobhunter', 'description' => 'Job board with source adapters and match scoring.', 'position' => 0]);
        $cp->certifications()->create(['name' => 'AWS Cloud Practitioner', 'issuer' => 'Amazon Web Services', 'issued_on' => '2024-05-01']);
        $cp->skills()->sync(collect(['PHP', 'Laravel', 'MySQL', 'Redis'])->mapWithKeys(fn ($n) => [\App\Models\Skill::findOrCreateByName($n)->id => []])->all());
        // Phase PF1 fixtures: the profile sections added later (test DB only).
        $cp->publications()->create(['title' => 'Indexing strategies for MySQL', 'publisher' => 'Nile Tech Review',
            'url' => 'https://example.test/articles/indexing', 'published_on' => '2025-04-10',
            'description' => 'How compound indexes behave under range filters, measured on a 40M row table.']);
        $cp->awards()->create(['title' => 'Engineer of the year', 'issuer' => 'Nile Robotics', 'awarded_on' => '2024-12-01']);
        $cp->volunteerExperiences()->create(['organisation' => 'Resala', 'role' => 'Mentor',
            'started_on' => '2023-01-15', 'ended_on' => '2023-09-15', 'description' => 'Weekly Laravel sessions for computer science students.']);
        $u->forceFill(['profile_slug' => 'e2e-candidate', 'profile_public' => true,
            'profile_about' => 'I build backend systems in Laravel. Currently looking for remote work.'])->save();

        $private = User::factory()->create(['name' => 'Karim Adel', 'email' => 'e2e-private@example.test', 'password' => bcrypt('E2e-fixture-pass-1')]);
        $private->assignRole('candidate');
        $private->profile()->create([]);
        \App\Models\CandidateProfile::factory()->create(['user_id' => $private->id, 'full_name' => 'Karim Adel', 'email' => 'e2e-private@example.test', 'headline' => 'Data analyst']);
        $private->forceFill(['profile_slug' => 'e2e-private', 'profile_public' => false])->save();

        // Phase C1 fixtures: a filled company page and a second person for the social tests (test DB only).
        \App\Models\Company::where('normalized_name', 'marsa payments')->first()?->forceFill([
            'tagline' => 'Payments infrastructure for the Gulf',
            'about' => 'We build payment rails for merchants across the Gulf.',
            'specialties' => ['Payments', 'APIs', 'Settlements'],
            'founded_year' => 2018,
        ])->save();

        \App\Models\Company::firstOrCreate(
            ['normalized_name' => \App\Services\Sources\Normalizer::company('Falcon Cloud Systems')],
            ['name' => 'Falcon Cloud Systems', 'industry' => 'software industry', 'country' => 'United Arab Emirates', 'city' => 'Dubai']
        );

        // Two tracked applications so the staff user page has real rows to show.
        if ($this->option('real')) {
            $stages = ['applied', 'interview'];
            foreach (\App\Models\Job::whereNotNull('company_name')->orderByDesc('published_at')->limit(2)->get() as $i => $job) {
                \App\Models\Application::firstOrCreate(
                    ['user_id' => $u->id, 'job_id' => $job->id, 'title' => $job->title],
                    ['company_name' => $job->company_name, 'stage' => $stages[$i], 'applied_at' => now()->subDays(10 - $i), 'next_action_at' => now()->addDays(3)]
                );
            }
        } else {
            foreach ([['Backend Engineer', 'Marsa Payments', 'applied'], ['Data Analyst', 'Nile Systems', 'interview']] as $i => [$title, $company, $stage]) {
                \App\Models\Application::firstOrCreate(
                    ['user_id' => $u->id, 'job_id' => null, 'title' => $title],
                    ['company_name' => $company, 'stage' => $stage, 'applied_at' => now()->subDays(10 - $i), 'next_action_at' => now()->addDays(3)]
                );
            }
            // One upcoming interview the user recorded themselves (test DB only), for the dashboard card.
            $interviewApp = \App\Models\Application::where('user_id', $u->id)->where('title', 'Data Analyst')->first();
            \App\Models\ApplicationInterview::firstOrCreate(
                ['application_id' => $interviewApp->id, 'user_id' => $u->id],
                ['scheduled_at' => now()->addDays(2), 'kind' => 'video', 'outcome' => 'pending']
            );
        }

        $second = User::factory()->create(['name' => 'Salma Farouk', 'email' => 'e2e-second@example.test', 'password' => bcrypt('E2e-fixture-pass-1')]);
        $second->assignRole('candidate');
        $second->profile()->create([]);
        \App\Models\CandidateProfile::factory()->create(['user_id' => $second->id, 'full_name' => 'Salma Farouk', 'headline' => 'Product designer']);
        // Phase PF2 fixtures: one accepted recommendation and two endorsements, so the counts are real (test DB only).
        \App\Models\ProfileRecommendation::create([
            'candidate_profile_id' => $cp->id, 'author_id' => $second->id,
            'relationship' => 'Worked together at Nile Robotics',
            'body' => 'Omar took over the billing rewrite and shipped it without a single rollback.',
            'status' => \App\Models\ProfileRecommendation::ACCEPTED,
        ]);
        foreach (['PHP', 'Laravel'] as $skillName) {
            \App\Models\SkillEndorsement::firstOrCreate([
                'candidate_profile_id' => $cp->id,
                'skill_id' => \App\Models\Skill::findOrCreateByName($skillName)->id,
                'endorser_id' => $second->id,
            ]);
        }

        // Phase REV1 fixture: the candidate follows the Gulf company and reviewed it (test DB only).
        if ($gulfCompany) {
            \App\Models\CompanyWatch::firstOrCreate(['user_id' => $u->id, 'company_id' => $gulfCompany->id]);
            \App\Models\CompanyReview::firstOrCreate(
                ['company_id' => $gulfCompany->id, 'user_id' => $u->id],
                ['rating' => 4, 'title' => 'Clear process, real engineering', 'body' => 'Two interviews, both technical and fair, and the team answered every question about the stack.']
            );
        }

        // Phase MOD1 fixture: one open report, so the moderation queue has a real row (test DB only).
        if (! \App\Models\ContentReport::where('reporter_id', $u->id)->exists()) {
            $reportedPost = \App\Models\Post::create([
                'user_id' => $second->id, 'body' => 'Reported fixture post: buy my thing, cheapest prices.', 'visibility' => \App\Models\Post::PUBLIC,
            ]);
            \App\Services\Moderation\Moderation::report($u, 'post', $reportedPost->id, 'Looks like spam, not a real job update.');
        }

        $this->info('E2E fixtures ready (fake HTTP, test DB).');

        return self::SUCCESS;
    }

    /** Copy the newest real imported jobs (and their companies) from the dev database, read-only, for honest screenshots. */
    private function copyRealJobs(): void
    {
        $this->assertTestDatabaseOnly();
        config(['database.connections.jobhunter_dev' => array_merge(config('database.connections.mysql'), ['database' => 'jobhunter', 'username' => 'root', 'password' => ''])]);
        $dev = DB::connection('jobhunter_dev');
        $jobs = $dev->table('jobs')->whereNotNull('published_at')->orderByDesc('published_at')->limit(500)->get()
            ->map(fn ($r) => (array) $r)->all();
        if ($jobs === []) {
            $this->warn('No real jobs found in the dev database; fixtures only.');

            return;
        }
        // Companies first: jobs.company_id is a foreign key. An id already taken by a fixture
        // company is a different company, so the job keeps its company_name text but no link.
        // Real mode shows only real jobs: drop the fixture jobs first (test database only, guarded in handle()).
        DB::table('jobs')->delete();
        $taken = DB::table('companies')->pluck('id')->flip();
        $companyIds = collect($jobs)->pluck('company_id')->filter()->unique()->values()->all();
        if ($companyIds !== []) {
            $companies = $dev->table('companies')->whereIn('id', $companyIds)->get()->map(fn ($r) => (array) $r)->all();
            foreach (array_chunk($companies, 100) as $chunk) {
                DB::table('companies')->insertOrIgnore($chunk);
            }
        }
        foreach ($jobs as &$job) {
            if ($job['company_id'] !== null && isset($taken[$job['company_id']])) {
                $job['company_id'] = null;
            }
        }
        unset($job);
        foreach (array_chunk($jobs, 100) as $chunk) {
            DB::table('jobs')->insert($chunk);
        }
        $present = DB::table('jobs')->whereIn('id', collect($jobs)->pluck('id'))->count();
        DB::purge('jobhunter_dev');
        if ($present !== count($jobs)) {
            throw new \RuntimeException("Real-job copy is partial: {$present} of ".count($jobs).' rows landed. Nothing was skipped silently.');
        }
        $this->info('Copied '.count($jobs).' real jobs from the dev database.');
    }
}

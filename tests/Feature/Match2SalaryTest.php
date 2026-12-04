<?php

use App\Models\Job;
use App\Services\Jobs\SalaryParser;
use App\Services\Matching\Candidate;
use App\Services\Matching\MatchEngine;
use App\Services\Matching\Weights;
use Illuminate\Support\Facades\DB;

function m2Job(array $o = []): Job
{
    static $n = 0; $n++;

    return Job::create(array_merge(['title' => "Dev $n", 'normalized_title' => "m2 $n", 'company_name' => 'Acme', 'location' => 'Remote', 'country' => 'Egypt', 'workplace_type' => 'remote',
        'description' => '<p>We use PHP.</p>', 'application_url' => 'https://example.com/m2/'.$n, 'fingerprint' => hash('sha256', "m2$n".microtime()), 'status' => 'active',
        'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now()], $o));
}
function m2Sal(string $html, ?string $cur = null, ?string $country = null): ?array { return SalaryParser::fromText($html, $cur, $country); }

it('reads explicit ranges, k suffixes, European thousands and every period, annualising only with a stated period', function () {
    expect(m2Sal('<p>Salary: €50.000 - €65.000 per year</p>'))->toBe(['min' => 50000, 'max' => 65000, 'currency' => 'EUR', 'period' => 'year'])
        ->and(m2Sal('The range is USD 60k-80k annually.'))->toBe(['min' => 60000, 'max' => 80000, 'currency' => 'USD', 'period' => 'year'])
        ->and(m2Sal('£45,000 a year plus benefits'))->toBe(['min' => 45000, 'max' => 45000, 'currency' => 'GBP', 'period' => 'year'])
        ->and(m2Sal('We pay US$ 4,000 per month'))->toBe(['min' => 4000, 'max' => 4000, 'currency' => 'USD', 'period' => 'month'])
        ->and(m2Sal('Rate: EGP 600 - EGP 800 per hour'))->toBe(['min' => 600, 'max' => 800, 'currency' => 'EGP', 'period' => 'hour'])
        ->and(m2Sal('Paid EUR 300 per day'))->toBe(['min' => 300, 'max' => 300, 'currency' => 'EUR', 'period' => 'day'])
        ->and(m2Sal('up to GBP 9,000 per month'))->toBe(['min' => null, 'max' => 9000, 'currency' => 'GBP', 'period' => 'month'])
        ->and(m2Sal('From EGP 25,000 monthly'))->toBe(['min' => 25000, 'max' => null, 'currency' => 'EGP', 'period' => 'month'])
        ->and(m2Sal('base pay range for this role is: $80/hr-100/hr.', null, 'United States'))->toBe(['min' => 80, 'max' => 100, 'currency' => 'USD', 'period' => 'hour']);
});

it('returns nothing when the text is ambiguous: negotiable, no period, bare $ without evidence, bonus, funding, two different figures', function () {
    expect(m2Sal('Compensation: negotiable'))->toBeNull()
        ->and(m2Sal('Salary EUR 80k'))->toBeNull()                                   // no period
        ->and(m2Sal('Pay: $90,000 per year'))->toBeNull()                            // bare $: which dollar?
        ->and(m2Sal('Pay: $90,000 per year', null, 'United States'))->not->toBeNull()
        ->and(m2Sal('Pay: $90,000 per year', 'CAD', null)['currency'])->toBe('CAD')
        ->and(m2Sal('A EUR 5,000 sign-on bonus per year'))->toBeNull()
        ->and(m2Sal('We raised USD 50 million in Series B'))->toBeNull()
        ->and(m2Sal('USD 5,000 per month or USD 60,000 per year'))->toBeNull()      // two figures, no clear salary sentence
        ->and(m2Sal('USD 1 per hour'))->toBeNull()                                   // below the sanity bound
        ->and(m2Sal('Annual revenue of EUR 40,000,000 per year'))->toBeNull();
});

it('a source figure gets a period only from the same amounts, a salary sentence, or a source that documents annual', function () {
    expect(SalaryParser::periodForFields('Salary per month.', 3000, 4000, 'USD'))->toBe('month')
        ->and(SalaryParser::periodForFields('Annual salary.', 60000, 80000, 'EUR'))->toBe('year')
        ->and(SalaryParser::periodForFields('We offer annual leave and monthly meetings', 60000, 80000, 'EUR'))->toBeNull()
        ->and(SalaryParser::periodForFields('No period stated.', 60000, 80000, 'EUR'))->toBeNull()
        ->and(SalaryParser::periodForFields('The fee is EUR 60,000 per year, EUR 80,000 per month', 60000, 80000, 'EUR'))->toBeNull();   // conflicting
    $src = DB::table('sources')->where('key', 'himalayas')->value('id');
    $j = m2Job(['salary_min' => 60000, 'salary_max' => 80000, 'salary_currency' => 'EUR']);
    expect($j->salary_period)->toBeNull();
    DB::table('source_job_records')->insert(['job_id' => $j->id, 'source_id' => $src, 'external_id' => 'x', 'original_url' => 'https://e.test/x', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    $j->description = '<p>Changed text.</p>'; $j->save();
    $j = $j->fresh();
    expect([$j->salary_period, $j->salary_period_basis])->toBe(['year', 'source'])->and($j->salary_max_usd_year)->toBe((int) round(80000 * 1.08));
    // a merged job with a record from any other source is not covered
    $other = DB::table('sources')->where('key', 'jobicy')->value('id');
    DB::table('source_job_records')->insert(['job_id' => $j->id, 'source_id' => $other, 'external_id' => 'y', 'original_url' => 'https://e.test/y', 'first_seen_at' => now(), 'last_seen_at' => now()]);
    $j->description = '<p>Changed again.</p>'; $j->save();
    expect($j->fresh()->salary_period)->toBeNull();
});

it('a text salary is stored apart from the source fields and feeds the matcher; a from-only figure never fakes a match', function () {
    $j = m2Job(['description' => '<p>Compensation range: USD 3,000 - USD 3,500 per month</p>'])->fresh();
    expect([$j->salary_min, $j->salary_max, $j->salary_currency])->toBe([null, null, null])
        ->and([$j->salary_text_min, $j->salary_text_max, $j->salary_text_currency, $j->salary_period, $j->salary_period_basis])->toBe([3000, 3500, 'USD', 'month', 'text'])
        ->and($j->salary_max_usd_year)->toBe(42000);
    $u = makeUser();
    $u->candidateProfile->update(['headline' => null, 'current_position' => null, 'remote_preference' => null, 'expected_salary' => 3000, 'salary_currency' => 'USD', 'current_country' => null, 'relocation_preference' => null, 'years_of_experience' => null]);
    $u->candidateProfile->preferences()->updateOrCreate([], ['salary_floor_period' => 'month', 'target_titles' => ['Backend Developer']]);
    $c = Candidate::for($u->fresh());
    $sal = fn (Job $x) => MatchEngine::score($c, $x, Weights::get())['components']['salary'];
    expect($sal($j)['status'])->toBe('match')->and($sal($j)['note'][0])->toBe('salary_reaches');
    $from = m2Job(['description' => '<p>Salary from USD 4,000 per month</p>'])->fresh();
    expect($sal($from)['note'][0])->toBe('salary_from_reaches')->and($sal($from)['status'])->toBe('match');
    $low = m2Job(['description' => '<p>Salary from USD 1,000 per month</p>'])->fresh();
    expect($sal($low)['status'])->toBe('unknown')->and($sal($low)['note'][0])->toBe('salary_from_only');
    $none = m2Job(['description' => '<p>Compensation: negotiable.</p>'])->fresh();
    expect($sal($none)['status'])->toBe('unknown')->and($sal($none)['note'][0])->toBe('salary_job_none');
});

it('the corpus-built skills are detected, and generic words that were reviewed and rejected are not', function () {
    $found = array_keys(\App\Services\Matching\Text::skills('We use Snowflake, BigQuery, Airflow and ETL pipelines. Experience with LLMs, SaaS, CRM (HubSpot), OAuth/SSO, GDPR, observability with Datadog and Terraform. Build REST and API integrations. Good PowerPoint.'));
    expect($found)->toContain('snowflake')->toContain('bigquery')->toContain('airflow')->toContain('etl')->toContain('llm')->toContain('saas')->toContain('crm')
        ->toContain('identity and access')->toContain('compliance frameworks')->toContain('observability')->toContain('terraform')->toContain('rest api')->toContain('powerpoint');
    // Reviewed and left out on purpose: generic or not a skill ("cloud", "automation", "management", "unity" as in a product name, "rag" as a word, "bi").
    expect(\App\Services\Matching\Text::skills('Cloud automation management, Unity Catalog, a rag cloth, bi-weekly, support, growth, benefits'))->toBe([]);
});

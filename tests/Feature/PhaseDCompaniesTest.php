<?php

use App\Livewire\Candidate\Companies;
use App\Livewire\Candidate\CompanyDetail;
use App\Models\Company;
use App\Models\Job;
use App\Services\Companies\CompanyEnricher;
use App\Services\Sources\RateLimitedException;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function wdSearch(): array
{
    return ['search' => [
        ['id' => 'Q100', 'label' => 'Fixture Co', 'description' => 'software company'],
        ['id' => 'Q999', 'label' => 'Fixture Co Bakery', 'description' => 'bakery'],
    ]];
}

function wdEntity(): array
{
    return ['entities' => ['Q100' => [
        'labels' => ['en' => ['value' => 'Fixture Co']],
        'descriptions' => ['en' => ['value' => 'software company']],
        'claims' => [
            'P856' => [['mainsnak' => ['datavalue' => ['value' => 'https://fixture.example']]]],
            'P17' => [['mainsnak' => ['datavalue' => ['value' => ['id' => 'Q30']]]]],
            'P159' => [['mainsnak' => ['datavalue' => ['value' => ['id' => 'Q60']]]]],
            'P452' => [['mainsnak' => ['datavalue' => ['value' => ['id' => 'Q800']]]]],
            'P571' => [['mainsnak' => ['datavalue' => ['value' => ['time' => '+2011-01-01T00:00:00Z']]]]],
            'P1128' => [['mainsnak' => ['datavalue' => ['value' => ['amount' => '+1500']]]]],
        ],
    ]]];
}

function wdLabels(): array
{
    return ['entities' => [
        'Q30' => ['labels' => ['en' => ['value' => 'United States of America']]],
        'Q60' => ['labels' => ['en' => ['value' => 'New York City']]],
        'Q800' => ['labels' => ['en' => ['value' => 'software industry']]],
    ]];
}

function gleifResp(): array
{
    return ['data' => [[
        'id' => '529900T8BM49AURSDO55',
        'attributes' => [
            'entity' => ['legalName' => ['name' => 'Fixture Co LLC'], 'legalAddress' => ['country' => 'US', 'city' => 'New York'], 'status' => 'ACTIVE'],
            'registration' => ['registrationStatus' => 'ISSUED'],
        ],
    ]]];
}

function fakeWikidata(): void
{
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['wikidata.org/*action=wbsearchentities*' => Http::response(wdSearch()), 'wikidata.org/*ids=Q100*' => Http::response(wdEntity()), 'wikidata.org/*' => Http::response(wdLabels())]);
}

it('enriches a company from Wikidata: exact label match only, empty fields filled, attribution stored', function () {
    fakeWikidata();
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co']);
    $r = CompanyEnricher::enrich($c, 'wikidata');
    expect($r['status'])->toBe('enriched');
    $c->refresh();
    expect($c->wikidata_qid)->toBe('Q100')->and($c->website)->toBe('https://fixture.example')
        ->and($c->country)->toBe('United States of America')->and($c->city)->toBe('New York City')
        ->and($c->industry)->toBe('software industry')->and($c->employee_count)->toBe(1500)
        ->and($c->founded_year)->toBe(2011)->and($c->description)->toBe('software company')
        ->and($c->wikidata_enriched_at)->not->toBeNull();
    expect(CompanyEnricher::enrich($c, 'wikidata')['status'])->toBe('already');
});

it('never overwrites a field that is already set and never stores a fuzzy match', function () {
    Http::fake(['wikidata.org/*action=wbsearchentities*' => Http::response(['search' => [['id' => 'Q999', 'label' => 'Fixture Co Bakery', 'description' => 'bakery']]])]);
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co']);
    expect(CompanyEnricher::enrich($c, 'wikidata')['status'])->toBe('no_match')->and($c->fresh()->wikidata_qid)->toBeNull();

    fakeWikidata();
    $c2 = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co 2', 'country' => 'Egypt']);
    CompanyEnricher::enrich($c2, 'wikidata');
    expect($c2->fresh()->country)->toBe('Egypt');
});

it('enriches a company from GLEIF: legal suffix is ignored when matching', function () {
    Http::fake(['api.gleif.org/*' => Http::response(gleifResp())]);
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co']);
    $r = CompanyEnricher::enrich($c, 'gleif');
    expect($r['status'])->toBe('enriched');
    $c->refresh();
    expect($c->lei)->toBe('529900T8BM49AURSDO55')->and($c->legal_name)->toBe('Fixture Co LLC')
        ->and($c->entity_status)->toBe('ISSUED')->and($c->country)->toBe('US')->and($c->gleif_enriched_at)->not->toBeNull();
});

it('respects 429: raises RateLimitedException and stores nothing', function () {
    Http::fake(['api.gleif.org/*' => Http::response('', 429, ['Retry-After' => '60'])]);
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co']);
    expect(fn () => CompanyEnricher::enrich($c, 'gleif'))->toThrow(RateLimitedException::class);
    expect($c->fresh()->lei)->toBeNull()->and($c->fresh()->gleif_enriched_at)->toBeNull();
});

it('directory lists companies with job counts; detail shows profile, attribution and open jobs', function () {
    $u = makeUser('candidate');
    $c = Company::create(['name' => 'Gulf Fixture Tech', 'normalized_name' => 'gulf fixture tech', 'country' => 'United Arab Emirates', 'wikidata_qid' => 'Q100', 'wikidata_enriched_at' => now(), 'lei' => '529900T8BM49AURSDO55', 'gleif_enriched_at' => now()]);
    $j = Job::create(['company_id' => $c->id, 'title' => 'D Job', 'normalized_title' => 'd job', 'company_name' => 'Gulf Fixture Tech', 'location' => 'Dubai, UAE', 'country' => 'UAE', 'workplace_type' => 'remote', 'application_url' => 'https://e.test/d1', 'description' => '<p>x</p>', 'fingerprint' => hash('sha256', 'dj1'), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now()]);
    Job::create(['company_id' => $c->id, 'title' => 'Old Job', 'normalized_title' => 'old job', 'company_name' => 'Gulf Fixture Tech', 'application_url' => 'https://e.test/d2', 'description' => '<p>x</p>', 'fingerprint' => hash('sha256', 'dj2'), 'status' => 'expired', 'first_discovered_at' => now(), 'last_seen_at' => now()]);
    Livewire::actingAs($u)->test(Companies::class)->assertSee('Gulf Fixture Tech')->assertSee('1 job');
    Livewire::actingAs($u)->test(CompanyDetail::class, ['company' => $c])
        ->assertSee('United Arab Emirates')->assertSee('D Job')->assertDontSee('Old Job')
        ->assertSee('wikidata.org/wiki/Q100')->assertSee('529900T8BM49AURSDO55')
        ->assertDontSee('lookup-wikidata'); // admin buttons hidden from candidates
    Livewire::actingAs($u)->test(Companies::class)->set('q', 'nothing-matches')->assertDontSee('Gulf Fixture Tech');
});

it('admin lookup buttons make one real request; a candidate gets 403', function () {
    fakeWikidata();
    $admin = makeUser('super_admin'); $cand = makeUser('candidate');
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co']);
    Livewire::actingAs($cand)->test(CompanyDetail::class, ['company' => $c])->call('lookup', 'wikidata')->assertStatus(403);
    expect($c->fresh()->wikidata_qid)->toBeNull();
    Livewire::actingAs($admin)->test(CompanyDetail::class, ['company' => $c])->call('lookup', 'wikidata')->assertSee('Updated from Wikidata');
    expect($c->fresh()->wikidata_qid)->toBe('Q100');
    Http::assertSentCount(3); // search + entity + labels
});

it('a guest is redirected to login for company pages', function () {
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co']);
    $this->get('/companies')->assertRedirect('/login');
    $this->get('/companies/'.$c->id)->assertRedirect('/login');
});

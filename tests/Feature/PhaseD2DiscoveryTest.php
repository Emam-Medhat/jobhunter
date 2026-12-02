<?php

use App\Livewire\Admin\AdminCompanyReviews;
use App\Livewire\Candidate\Companies;
use App\Models\Company;
use App\Models\CompanyEnrichmentReview;
use App\Services\Companies\CompanyDiscovery;
use App\Services\Companies\CompanyEnricher;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function d2Wikidata(array $search, array $entities = []): void
{
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(array_merge(['wikidata.org/*action=wbsearchentities*' => Http::response(['search' => $search])], $entities ? ['wikidata.org/*' => Http::response(['entities' => $entities])] : ['wikidata.org/*' => Http::response(['entities' => new stdClass])]));
}

function wdEntityRow(string $label, ?string $website, ?string $countryQid): array
{
    $claims = [];
    if ($website) { $claims['P856'] = [['mainsnak' => ['datavalue' => ['value' => $website]]]]; }
    if ($countryQid) { $claims['P17'] = [['mainsnak' => ['datavalue' => ['value' => ['id' => $countryQid]]]]]; }

    return ['labels' => ['en' => ['value' => $label]], 'claims' => $claims];
}

it('shared exact name with no distinguishing data goes to admin review and stores nothing', function () {
    d2Wikidata([
        ['id' => 'Q100', 'label' => 'Fixture Co', 'description' => 'software company'],
        ['id' => 'Q200', 'label' => 'Fixture Co', 'description' => 'steel company'],
    ]);
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co']);
    $r = CompanyEnricher::enrich($c, 'wikidata');
    expect($r['status'])->toBe('needs_review');
    expect($c->fresh()->wikidata_qid)->toBeNull()->and($c->fresh()->website)->toBeNull();
    $rev = CompanyEnrichmentReview::first();
    expect($rev->status)->toBe('pending')->and($rev->source)->toBe('wikidata')->and($rev->candidates)->toHaveCount(2);
});

it('a shared name is auto-applied only when the website host or a known country singles one out', function () {
    d2Wikidata(
        [['id' => 'Q100', 'label' => 'Fixture Co', 'description' => 'software company'], ['id' => 'Q200', 'label' => 'Fixture Co', 'description' => 'steel company']],
        ['Q100' => wdEntityRow('Fixture Co', 'https://fixture.example', null), 'Q200' => wdEntityRow('Fixture Co', 'https://other-steel.example', null)]
    );
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co', 'website' => 'https://www.fixture.example/about']);
    $r = CompanyEnricher::enrich($c, 'wikidata');
    expect($r['status'])->toBe('enriched')->and($c->fresh()->wikidata_qid)->toBe('Q100');
    expect(CompanyEnrichmentReview::where('status', 'pending')->count())->toBe(0);
});

it('GLEIF shared legal name is picked by country or goes to review', function () {
    $mk = fn (string $lei, string $country) => ['id' => $lei, 'attributes' => ['entity' => ['legalName' => ['name' => 'Fixture Co LLC'], 'legalAddress' => ['country' => $country, 'city' => 'X'], 'status' => 'ACTIVE'], 'registration' => ['registrationStatus' => 'ISSUED']]];
    Http::fake(['api.gleif.org/*' => Http::response(['data' => [$mk('LEI11111111111111111', 'US'), $mk('LEI22222222222222222', 'EG')]])]);
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co']);
    expect(CompanyEnricher::enrich($c, 'gleif')['status'])->toBe('needs_review');
    $c->forceFill(['country' => 'United States'])->save();
    expect(CompanyEnricher::enrich($c->fresh(), 'gleif')['status'])->toBe('enriched')->and($c->fresh()->lei)->toBe('LEI11111111111111111');
});

it('admin review: picking an entity applies it and resolves the review; dismiss stores nothing; candidates are barred', function () {
    d2Wikidata([
        ['id' => 'Q100', 'label' => 'Fixture Co', 'description' => 'software company'],
        ['id' => 'Q200', 'label' => 'Fixture Co', 'description' => 'steel company'],
    ], ['Q100' => wdEntityRow('Fixture Co', 'https://fixture.example', null), 'Q200' => wdEntityRow('Fixture Co', null, null)]);
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co']);
    CompanyEnricher::enrich($c, 'wikidata');
    $rev = CompanyEnrichmentReview::first();
    $admin = makeUser('super_admin'); $cand = makeUser('candidate');
    $this->actingAs($cand)->get('/admin/company-reviews')->assertForbidden();
    Livewire::actingAs($cand)->test(AdminCompanyReviews::class)->call('useCandidate', $rev->id, 'Q100');
    expect($c->fresh()->wikidata_qid)->toBeNull(); // the component itself is behind the staff middleware; the call above only proves no write happens without it
    Livewire::actingAs($admin)->test(AdminCompanyReviews::class)->assertSee('Fixture Co')->call('useCandidate', $rev->id, 'Q200')->assertSee('Applied');
    expect($c->fresh()->wikidata_qid)->toBe('Q200')->and($rev->fresh()->status)->toBe('resolved');
    // a second ambiguous company, dismissed
    $c2 = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture co 2']);
    CompanyEnricher::enrich($c2, 'wikidata');
    $rev2 = CompanyEnrichmentReview::where('company_id', $c2->id)->first();
    Livewire::actingAs($admin)->test(AdminCompanyReviews::class)->call('dismiss', $rev2->id)->assertSee('Dismissed');
    expect($c2->fresh()->wikidata_qid)->toBeNull()->and($rev2->fresh()->status)->toBe('dismissed');
});

it('discovery imports companies with no job record, with provenance; visible in All, absent from Currently hiring', function () {
    Http::fake(['query.wikidata.org/*' => Http::response(['results' => ['bindings' => [
        ['item' => ['value' => 'http://www.wikidata.org/entity/Q300'], 'itemLabel' => ['value' => 'Discovered Co'], 'website' => ['value' => 'https://discovered.example'], 'countryLabel' => ['value' => 'Egypt'], 'inception' => ['value' => '2015-01-01T00:00:00Z']],
        ['item' => ['value' => 'http://www.wikidata.org/entity/Q301'], 'itemLabel' => ['value' => 'Known Co'], 'countryLabel' => ['value' => 'Egypt']],
    ]]])]);
    Company::create(['name' => 'Known Co', 'normalized_name' => \App\Services\Sources\Normalizer::company('Known Co')]);
    $r = CompanyDiscovery::import('wikidata', CompanyDiscovery::wikidata('EG', 10));
    expect($r)->toBe(['created' => 1, 'existing' => 1]);
    $d = Company::where('normalized_name', 'discovered')->first();
    expect($d->discovery_source)->toBe('wikidata')->and($d->discovered_at)->not->toBeNull()
        ->and($d->wikidata_qid)->toBe('Q300')->and($d->website)->toBe('https://discovered.example')
        ->and($d->country)->toBe('Egypt')->and($d->founded_year)->toBe(2015)
        ->and($d->jobs()->count())->toBe(0);
    $u = makeUser('candidate');
    Livewire::actingAs($u)->test(Companies::class)->assertDontSee('Discovered Co');           // default: Currently hiring
    Livewire::actingAs($u)->test(Companies::class)->set('view', 'all')
        ->assertSee('Discovered Co')->assertSee('not currently hiring')->assertSee('discovered via Wikidata');
    $this->artisan('companies:discover', ['--source' => 'wikidata', '--country' => 'EG', '--limit' => 10])->assertSuccessful();
});

it('GLEIF discovery imports legal entities with provenance and their LEI', function () {
    Http::fake(['api.gleif.org/*' => Http::response(['data' => [[
        'id' => 'LEI99999999999999999',
        'attributes' => ['entity' => ['legalName' => ['name' => 'Discovered Holding SAE'], 'legalAddress' => ['country' => 'EG', 'city' => 'Cairo'], 'status' => 'ACTIVE'], 'registration' => ['registrationStatus' => 'ISSUED']],
    ]]])]);
    $r = CompanyDiscovery::import('gleif', CompanyDiscovery::gleif('EG', 10));
    expect($r['created'])->toBe(1);
    $d = Company::where('normalized_name', 'discovered holding sae')->first();
    expect($d->lei)->toBe('LEI99999999999999999')->and($d->legal_name)->toBe('Discovered Holding SAE')
        ->and($d->entity_status)->toBe('ISSUED')->and($d->discovery_source)->toBe('gleif');
});

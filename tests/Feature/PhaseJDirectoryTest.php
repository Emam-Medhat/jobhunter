<?php

use App\Models\Company;
use App\Models\CompanyEnrichmentReview;
use App\Models\Job;
use App\Services\Companies\CompanyImporter;
use App\Services\Companies\SecEdgar;
use Illuminate\Support\Facades\DB;

// Phase J: Global Companies Directory. Real MySQL (jobhunter_test), fixtures only - no live HTTP in tests.

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toEndWith('_test');
});

it('has the Phase J schema: registry columns, filter indexes and the provenance table', function () {
    foreach (['careers_url', 'ch_number', 'sec_cik', 'last_verified_at'] as $col) {
        expect(Schema::hasColumn('companies', $col))->toBeTrue();
    }
    expect(Schema::hasTable('company_source_links'))->toBeTrue();
    $idx = collect(DB::select("SHOW INDEX FROM companies"))->pluck('Column_name');
    foreach (['country', 'city', 'industry', 'employee_count'] as $col) {
        expect($idx)->toContain($col);
    }
    Company::create(['name' => 'Dup CH Co', 'normalized_name' => 'dupchco', 'ch_number' => '00000001']);
    $dup = new Company(['name' => 'Dup CH Co 2', 'normalized_name' => 'dupchco2', 'ch_number' => '00000001']);
    expect(fn () => $dup->save())->toThrow(\Illuminate\Database\QueryException::class);
});

it('maps a real recorded EDGAR payload (Apple, captured live 2026-12-03)', function () {
    $j = json_decode(file_get_contents(base_path('tests/Fixtures/sec-edgar-cik320193.json')), true);
    $m = SecEdgar::map($j);
    expect($m['legal_name'])->toBe('Apple Inc.')
        ->and($m['cik'])->toBe('0000320193')   // EDGAR publishes the padded 10-digit CIK
        ->and($m['industry'])->toBe('Electronic Computers')
        ->and($m['tickers'])->toContain('AAPL')
        ->and($m['city'])->not->toBeEmpty()
        ->and($m['country'])->toBe('United States')   // EDGAR omits country on US addresses; stateOrCountry=CA implies US
        ->and($m['website'])->toBeNull();   // EDGAR has no corporate site; never invent one
});

it('creates a new registry company with provenance and last-verified', function () {
    $r = CompanyImporter::import(['legal_name' => 'Registry Test Corp', 'entity_status' => 'active', 'country' => 'United States', 'city' => 'Austin', 'industry' => 'Software'], 'sec_edgar', 'sec_cik', '9999999');
    expect($r['status'])->toBe('created');
    $c = Company::find($r['company_id']);
    expect($c->sec_cik)->toBe('9999999')->and($c->country)->toBe('United States')->and($c->last_verified_at)->not->toBeNull();
    $link = DB::table('company_source_links')->where('company_id', $c->id)->where('source_key', 'sec_edgar')->where('external_id', '9999999')->first();
    expect($link)->not->toBeNull()->and($link->first_seen_at)->not->toBeNull();
});

it('attaches a registry id to an exact-name existing company without duplicating it', function () {
    $c = Company::create(['name' => 'Fixture Co', 'normalized_name' => 'fixture']);   // Normalizer strips the 'co' suffix
    $r = CompanyImporter::import(['legal_name' => 'Fixture Co', 'country' => 'United Kingdom'], 'companies_house', 'ch_number', '12345678');
    expect($r['status'])->toBe('attached')->and($r['company_id'])->toBe($c->id);
    expect(Company::where('normalized_name', 'fixture')->count())->toBe(1);
    expect(Company::find($c->id)->ch_number)->toBe('12345678');
});

it('queues a review when the registry id is held by a different company, never auto-merges', function () {
    Company::create(['name' => 'Holder Ltd', 'normalized_name' => 'holderltd', 'ch_number' => '22222222']);
    $r = CompanyImporter::import(['legal_name' => 'Completely Other Name Ltd'], 'companies_house', 'ch_number', '22222222');
    expect($r['status'])->toBe('conflict');
    expect(CompanyEnrichmentReview::where('source', 'companies_house')->where('status', 'pending')->count())->toBe(1);
    expect(Company::where('normalized_name', 'completely other name')->count())->toBe(0);   // nothing created
});

it('queues a review on a fuzzy match instead of creating a duplicate', function () {
    Company::create(['name' => 'Acme Widgets', 'normalized_name' => 'acme widgets', 'city' => 'Leeds']);
    $r = CompanyImporter::import(['legal_name' => 'Acme Widgets Holdings Ltd', 'city' => 'Leeds'], 'companies_house', 'ch_number', '33333333');
    expect($r['status'])->toBe('needs_review');
    expect(Company::count())->toBe(1);
    expect(CompanyEnrichmentReview::where('status', 'pending')->count())->toBe(1);
});

it('re-import updates last_verified_at and bumps last_seen_at without duplicating rows', function () {
    CompanyImporter::import(['legal_name' => 'Reimport Corp', 'country' => 'United States'], 'sec_edgar', 'sec_cik', '8888888');
    $first = Company::where('sec_cik', '8888888')->first();
    $seen1 = DB::table('company_source_links')->where('company_id', $first->id)->first()->last_seen_at;
    sleep(1);
    CompanyImporter::import(['legal_name' => 'Reimport Corp', 'country' => 'United States', 'city' => 'Boston'], 'sec_edgar', 'sec_cik', '8888888');
    $second = Company::where('sec_cik', '8888888')->first();
    expect(Company::where('sec_cik', '8888888')->count())->toBe(1)
        ->and(DB::table('company_source_links')->where('company_id', $first->id)->count())->toBe(1)
        ->and(DB::table('company_source_links')->where('company_id', $first->id)->first()->last_seen_at)->not->toBe($seen1)
        ->and($second->city)->toBe('Boston');
    expect($second->last_verified_at->greaterThan($first->last_verified_at))->toBeTrue();
});

it('never overwrites an already-set field on import', function () {
    Company::create(['name' => 'Keepme Corp', 'normalized_name' => 'keepmecorp', 'country' => 'Egypt']);
    CompanyImporter::import(['legal_name' => 'Keepme Corp', 'country' => 'United States'], 'sec_edgar', 'sec_cik', '7777777');
    expect(Company::where('normalized_name', 'keepmecorp')->first()->country)->toBe('Egypt');
});

it('importing companies does not touch job sources or their enabled flags (requirement 8)', function () {
    $before = DB::table('sources')->select('id', 'key', 'status', 'enabled')->get()->map(fn ($s) => (array) $s)->all();
    CompanyImporter::import(['legal_name' => 'Sources Untouched Corp'], 'sec_edgar', 'sec_cik', '6666666');
    CompanyImporter::import(['legal_name' => 'Sources Untouched Two Ltd'], 'companies_house', 'ch_number', '55555555');
    $after = DB::table('sources')->select('id', 'key', 'status', 'enabled')->get()->map(fn ($s) => (array) $s)->all();
    expect($after)->toEqual($before);
});

it('the hiring filter returns only companies with active jobs (requirement 3)', function () {
    $u = makeUser('candidate');
    $hiring = Company::create(['name' => 'Hiring Co', 'normalized_name' => 'hiringco']);
    $expired = Company::create(['name' => 'Expired Co', 'normalized_name' => 'expiredco']);
    $none = Company::create(['name' => 'Quiet Co', 'normalized_name' => 'quietco']);
    Job::create(['title' => 'Active Role', 'normalized_title' => 'active role', 'company_id' => $hiring->id, 'company_name' => 'Hiring Co', 'status' => 'active', 'description' => 'x', 'application_url' => 'https://x.test/a', 'fingerprint' => str_repeat('a', 64), 'first_discovered_at' => now(), 'last_seen_at' => now()]);
    Job::create(['title' => 'Old Role', 'normalized_title' => 'old role', 'company_id' => $expired->id, 'company_name' => 'Expired Co', 'status' => 'expired', 'description' => 'x', 'application_url' => 'https://x.test/b', 'fingerprint' => str_repeat('b', 64), 'first_discovered_at' => now(), 'last_seen_at' => now()]);
    $this->actingAs($u)->get('/companies')
        ->assertSee('Hiring Co')->assertDontSee('Expired Co')->assertDontSee('Quiet Co');
});

it('filters the directory by country, city, sector, size and name (requirement 2)', function () {
    $u = makeUser('candidate');
    Company::create(['name' => 'Alpha Delta Co', 'normalized_name' => 'alphadeltaco', 'country' => 'Egypt', 'city' => 'Cairo', 'industry' => 'Banking', 'employee_count' => 75]);
    Company::create(['name' => 'Beta Gamma Co', 'normalized_name' => 'betagammaco', 'country' => 'France', 'city' => 'Paris', 'industry' => 'Retail', 'employee_count' => 5]);
    $this->actingAs($u);
    $this->get('/companies?view=all&country=Egypt')->assertSee('Alpha Delta Co')->assertDontSee('Beta Gamma Co');
    $this->get('/companies?view=all&city=Paris')->assertSee('Beta Gamma Co')->assertDontSee('Alpha Delta Co');
    $this->get('/companies?view=all&industry=Banking')->assertSee('Alpha Delta Co')->assertDontSee('Beta Gamma Co');
    $this->get('/companies?view=all&size=51-200')->assertSee('Alpha Delta Co')->assertDontSee('Beta Gamma Co');
    $this->get('/companies?view=all&q=Beta')->assertSee('Beta Gamma Co')->assertDontSee('Alpha Delta Co');
});

it('shows the not-complete honesty line and real per-source counts (requirement 7)', function () {
    $u = makeUser('candidate');
    CompanyImporter::import(['legal_name' => 'Honesty Corp'], 'sec_edgar', 'sec_cik', '4444444');
    $res = $this->actingAs($u)->get('/companies?view=all');
    $res->assertSee('not complete');
    $n = DB::table('company_source_links')->where('source_key', 'sec_edgar')->distinct()->count('company_id');
    $res->assertSee($n.' via SEC EDGAR');
});

it('the company page shows registry links, last-verified and the honesty line (requirement 5)', function () {
    $u = makeUser('candidate');
    CompanyImporter::import(['legal_name' => 'Profile Page Corp', 'country' => 'United States'], 'sec_edgar', 'sec_cik', '320193');
    $c = Company::where('sec_cik', '320193')->first();
    $this->actingAs($u)->get('/companies/'.$c->id)
        ->assertSee('SEC EDGAR CIK 320193')
        ->assertSee('Last verified')
        ->assertSee('not guaranteed complete or current');
});

it('refuses registry import actions for non-admins', function () {
    $u = makeUser('candidate');
    $c = Company::create(['name' => 'Guard Co', 'normalized_name' => 'guard co']);
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\CompanyDetail::class, ['company' => $c])
        ->call('importRegistry', 'sec_edgar')->assertForbidden();
});

it('admin registry import attaches a real-shaped EDGAR record (Http::fake on a recorded payload)', function () {
    $admin = makeUser('super_admin');
    $c = Company::create(['name' => 'Apple Inc.', 'normalized_name' => 'apple']);
    $payload = json_decode(file_get_contents(base_path('tests/Fixtures/sec-edgar-cik320193.json')), true);
    unset($payload['_captured']);
    Http::fake([
        'data.sec.gov/submissions/*' => Http::response($payload, 200),
        'www.sec.gov/files/*' => Http::response([['cik_str' => 320193, 'ticker' => 'AAPL', 'title' => 'Apple Inc.']], 200),
    ]);
    Livewire\Livewire::actingAs($admin)->test(\App\Livewire\Candidate\CompanyDetail::class, ['company' => $c])
        ->set('registryId', 'AAPL')
        ->call('importRegistry', 'sec_edgar')
        ->assertSet('message', 'Registry record attached to this company.');
    expect(Company::find($c->id)->sec_cik)->toBe('0000320193');
});

it('admin registry import reports when the Companies House key is missing', function () {
    $admin = makeUser('super_admin');
    $c = Company::create(['name' => 'No Key Co', 'normalized_name' => 'no key co']);
    Livewire\Livewire::actingAs($admin)->test(\App\Livewire\Candidate\CompanyDetail::class, ['company' => $c])
        ->set('registryId', '12345678')
        ->call('importRegistry', 'companies_house')
        ->assertStatus(422);
    expect($c->fresh()->ch_number)->toBeNull();
});

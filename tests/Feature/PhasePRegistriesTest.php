<?php

use App\Models\Company;
use App\Models\CompanyEnrichmentReview;
use App\Models\User;
use App\Services\Companies\CompanyImporter;
use App\Services\Companies\FinlandPrh;
use App\Services\Companies\FranceAnnuaire;
use App\Services\Companies\NorwayBrreg;
use Illuminate\Support\Facades\Http;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(fn () => $this->seed(\Database\Seeders\RolesAndPermissionsSeeder::class));

it('maps a French annuaire result (active and closed)', function () {
    Http::fake(['recherche-entreprises.api.gouv.fr/*' => Http::response(['results' => [[
        'siren' => '531680445', 'nom_raison_sociale' => 'TOTALENERGIES MARKETING FRANCE', 'nom_complet' => 'TOTALENERGIES MARKETING FRANCE',
        'etat_administratif' => 'A', 'activite_principale' => '46.71Z', 'siege' => ['libelle_commune' => 'NANTERRE'],
    ], [
        'siren' => '000000001', 'nom_raison_sociale' => null, 'nom_complet' => 'ANCIENNE SARL',
        'etat_administratif' => 'F', 'siege' => ['libelle_commune' => 'LYON'],
    ]]])]);
    $m = FranceAnnuaire::bySiren('531 680 445');   // spaces stripped, exact siren match among results
    expect($m['legal_name'])->toBe('TOTALENERGIES MARKETING FRANCE')
        ->and($m['status'])->toBe('Active')->and($m['country'])->toBe('France')
        ->and($m['city'])->toBe('NANTERRE')->and($m['industry'])->toBe('NAF 46.71Z')
        ->and($m['website'])->toBeNull();
    expect(FranceAnnuaire::map(['siren' => '1', 'nom_complet' => 'X', 'etat_administratif' => 'F', 'siege' => []])['status'])->toBe('Closed');
    expect(FranceAnnuaire::bySiren('123'))->toBeNull();   // malformed id: no HTTP call needed
});

it('maps a Norwegian enhet including bankruptcy and liquidation status', function () {
    Http::fake(['data.brreg.no/*' => Http::response([
        'organisasjonsnummer' => '923609016', 'navn' => 'EQUINOR ASA', 'konkurs' => false, 'underAvvikling' => false,
        'hjemmeside' => 'www.equinor.com', 'forretningsadresse' => ['kommune' => 'STAVANGER'],
        'naeringskode1' => ['beskrivelse' => 'Utvinning av raolje'],
    ])]);
    $m = NorwayBrreg::byOrgnr('923609016');
    expect($m['legal_name'])->toBe('EQUINOR ASA')->and($m['status'])->toBe('Active')
        ->and($m['country'])->toBe('Norway')->and($m['city'])->toBe('Stavanger')
        ->and($m['website'])->toBe('www.equinor.com');
    expect(NorwayBrreg::map(['organisasjonsnummer' => '1', 'navn' => 'X', 'konkurs' => true])['status'])->toBe('In bankruptcy');
    expect(NorwayBrreg::map(['organisasjonsnummer' => '1', 'navn' => 'X', 'konkurs' => false, 'underAvvikling' => true])['status'])->toBe('Under liquidation');
    expect(NorwayBrreg::byOrgnr('12'))->toBeNull();
});

it('returns null for an unknown Norwegian org number (404)', function () {
    Http::fake(['data.brreg.no/*' => Http::response([], 404)]);
    expect(NorwayBrreg::byOrgnr('999999999'))->toBeNull();
});

it('maps a Finnish PRH company (current name, English industry, status codes)', function () {
    Http::fake(['avoindata.prh.fi/*' => Http::response(['companies' => [[
        'businessId' => ['value' => '0112038-9'], 'status' => 2,
        'names' => [
            ['name' => 'Nokia Oyj', 'type' => '1', 'version' => 1],
            ['name' => 'Oy Nokia Ab', 'type' => '1', 'version' => 2, 'endDate' => '1997-08-31'],
        ],
        'mainBusinessLine' => ['descriptions' => [
            ['languageCode' => '1', 'description' => 'Paakonttorien toiminta'],
            ['languageCode' => '3', 'description' => 'Activities of head offices'],
        ]],
        'addresses' => [['type' => 1, 'postOffices' => [
            ['city' => 'ESBO', 'languageCode' => '2'], ['city' => 'ESPOO', 'languageCode' => '1'],
        ]]],
        'website' => ['url' => 'www.nokia.com'],
    ]]])]);
    $m = FinlandPrh::byBusinessId('0112038-9');
    expect($m['legal_name'])->toBe('Nokia Oyj')   // the current type-1 name, not the ended one
        ->and($m['status'])->toBe('Valid')->and($m['country'])->toBe('Finland')
        ->and($m['city'])->toBe('Espoo')   // Finnish-language post office preferred
        ->and($m['industry'])->toBe('Activities of head offices')
        ->and($m['website'])->toBe('www.nokia.com');
    expect(FinlandPrh::map(['businessId' => ['value' => '1'], 'names' => [], 'status' => 5])['status'])->toBe('Business ID invalidated');
    expect(FinlandPrh::byBusinessId('bad-id'))->toBeNull();
});

it('imports through the dedup ladder for all three keyless registries and links the source', function () {
    $r1 = CompanyImporter::import(['legal_name' => 'Societe Fixture', 'entity_status' => 'Active', 'country' => 'France', 'city' => 'Paris', 'industry' => null], 'fr_annuaire', 'fr_siren', '111222333');
    expect($r1['status'])->toBe('created');
    $c = Company::find($r1['company_id']);
    expect($c->fr_siren)->toBe('111222333')->and($c->discovery_source)->toBe('fr_annuaire')
        ->and($c->last_verified_at)->not->toBeNull();
    expect(DB::table('company_source_links')->where(['company_id' => $c->id, 'source_key' => 'fr_annuaire', 'external_id' => '111222333'])->exists())->toBeTrue();

    // second import of the same registry id updates in place (no duplicate)
    $r2 = CompanyImporter::import(['legal_name' => 'Societe Fixture', 'entity_status' => 'Active', 'country' => 'France', 'city' => 'Paris', 'industry' => null], 'fr_annuaire', 'fr_siren', '111222333');
    expect($r2['status'])->toBe('updated')->and($r2['company_id'])->toBe($c->id);
    expect(Company::where('fr_siren', '111222333')->count())->toBe(1);

    // same exact name from a second registry -> identifiers attach to the SAME company (dedup ladder step 1)
    $other = CompanyImporter::import(['legal_name' => 'Autre Entreprise', 'entity_status' => null, 'country' => 'France', 'city' => null, 'industry' => null], 'fr_annuaire', 'fr_siren', '999888777');
    $r3 = CompanyImporter::import(['legal_name' => 'Autre Entreprise', 'entity_status' => null, 'country' => 'France', 'city' => null, 'industry' => null], 'no_brreg', 'no_orgnr', '999888777');
    expect($r3['status'])->toBe('attached')->and($r3['company_id'])->toBe($other['company_id']);
    $both = Company::find($other['company_id']);
    expect($both->fr_siren)->toBe('999888777')->and($both->no_orgnr)->toBe('999888777');   // both identifiers coexist on one company
    // identifier conflict with a different company -> review queue, never auto-merge
    $r4 = CompanyImporter::import(['legal_name' => 'Totally Different Name', 'entity_status' => null, 'country' => null, 'city' => null, 'industry' => null], 'fr_annuaire', 'fr_siren', '111222333');
    expect($r4['status'])->toBe('conflict');
    expect(CompanyEnrichmentReview::where('source', 'fr_annuaire')->where('status', 'pending')->exists())->toBeTrue();
});

it('rejects unknown registry sources and identifier columns', function () {
    CompanyImporter::import(['legal_name' => 'X'], 'opencorporates', 'oc_id', '1');
})->throws(Symfony\Component\HttpKernel\Exception\HttpException::class);

it('admin import buttons are forbidden to non-admins (component guard)', function () {
    $admin = User::factory()->create(['status' => 'active']);
    $admin->syncRoles([User::ROLE_SUPER_ADMIN]);
    $candidate = User::factory()->create(['status' => 'active']);
    $company = CompanyImporter::import(['legal_name' => 'Guard Fixture Oy', 'entity_status' => null, 'country' => 'Finland', 'city' => null, 'industry' => null], 'fi_prh', 'fi_ytunnus', '1234567-8');
    Http::fake(['avoindata.prh.fi/*' => Http::response(['companies' => []])]);

    Livewire\Livewire::actingAs($candidate)->test(\App\Livewire\Candidate\CompanyDetail::class, ['company' => Company::find($company['company_id'])])
        ->set('registryId', '0000000-0')->call('importRegistry', 'fi_prh')->assertForbidden();
    Livewire\Livewire::actingAs($admin)->test(\App\Livewire\Candidate\CompanyDetail::class, ['company' => Company::find($company['company_id'])])
        ->set('registryId', 'bad')->call('importRegistry', 'fi_prh')->assertStatus(422);   // malformed id, no HTTP
});

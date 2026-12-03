<?php

namespace App\Livewire\Candidate;

use App\Models\Company;
use App\Models\CompanyWatch;
use App\Services\Companies\CompaniesHouse;
use App\Services\Companies\FinlandPrh;
use App\Services\Companies\FranceAnnuaire;
use App\Services\Companies\NorwayBrreg;
use App\Services\Companies\CompanyEnricher;
use App\Services\Companies\CompanyImporter;
use App\Services\Companies\SecEdgar;
use App\Services\Sources\RateLimitedException;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CompanyDetail extends Component
{
    public Company $company;
    public ?string $message = null;

    public function mount(Company $company): void { $this->company = $company; }

    /** Admin-only manual lookup. This makes one real request to the chosen public API. */
    public function lookup(string $source): void
    {
        abort_unless(Auth::user()?->hasRole('super_admin'), 403);
        try {
            $r = CompanyEnricher::enrich($this->company, $source);
            $this->message = match ($r['status']) {
                'enriched' => 'Updated from '.($source === 'wikidata' ? 'Wikidata' : 'GLEIF').($r['changed'] ? ': '.implode(', ', $r['changed']) : ' (no new fields)').'.',
                'already' => 'Already checked. Use the command with --force to look again.',
                default => 'No exact match found. Nothing was stored.',
            };
        } catch (RateLimitedException $e) {
            $this->message = 'Rate limited; nothing stored. Try again later.';
        }
        $this->company->refresh();
    }

    public string $registryId = '';

    /** Admin-only: import/attach a Companies House or SEC EDGAR record to THIS company via the dedup ladder. One real request. */
    public function importRegistry(string $source): void
    {
        abort_unless(Auth::user()?->hasRole('super_admin'), 403);
        $id = trim($this->registryId);
        abort_unless($id !== '', 422, 'Enter a registry identifier.');
        try {
            if ($source === 'sec_edgar') {
                $m = ctype_digit($id) ? SecEdgar::byCik($id) : SecEdgar::byTicker($id);
                abort_unless($m, 422, 'No EDGAR record for '.$id);
                $r = CompanyImporter::import(['legal_name' => $m['legal_name'], 'entity_status' => null, 'country' => $m['country'], 'city' => $m['city'], 'industry' => $m['industry']], 'sec_edgar', 'sec_cik', $m['cik']);
            } elseif ($source === 'fr_annuaire') {
                $m = FranceAnnuaire::bySiren($id);
                abort_unless($m, 422, 'No French record for '.$id);
                $r = CompanyImporter::import(['legal_name' => $m['legal_name'], 'entity_status' => $m['status'], 'country' => $m['country'], 'city' => $m['city'], 'industry' => $m['industry']], 'fr_annuaire', 'fr_siren', $m['siren']);
            } elseif ($source === 'no_brreg') {
                $m = NorwayBrreg::byOrgnr($id);
                abort_unless($m, 422, 'No Norwegian record for '.$id);
                $r = CompanyImporter::import(['legal_name' => $m['legal_name'], 'entity_status' => $m['status'], 'country' => $m['country'], 'city' => $m['city'], 'industry' => $m['industry']], 'no_brreg', 'no_orgnr', $m['orgnr']);
            } elseif ($source === 'fi_prh') {
                $m = FinlandPrh::byBusinessId($id);
                abort_unless($m, 422, 'No Finnish record for '.$id);
                $r = CompanyImporter::import(['legal_name' => $m['legal_name'], 'entity_status' => $m['status'], 'country' => $m['country'], 'city' => $m['city'], 'industry' => $m['industry']], 'fi_prh', 'fi_ytunnus', $m['business_id']);
            } else {
                abort_unless(CompaniesHouse::configured(), 422, 'Companies House key not configured.');
                $m = CompaniesHouse::profile($id);
                abort_unless($m, 422, 'No Companies House record for '.$id);
                $r = CompanyImporter::import(['legal_name' => $m['legal_name'], 'entity_status' => $m['status'], 'country' => $m['country'], 'city' => $m['city'], 'industry' => $m['industry']], 'companies_house', 'ch_number', $m['number']);
            }
            $this->message = match ($r['status']) {
                'created' => 'Imported as a new company #'.$r['company_id'].' (name did not match this one; check the directory).',
                'attached', 'updated' => $r['company_id'] === $this->company->id
                    ? 'Registry record attached to this company.'
                    : 'Registry record attached to company #'.$r['company_id'].' (the existing exact-name match), not this one.',
                'conflict' => 'Conflict: that registry id is held by another company. A review item was queued.',
                default => 'Possible duplicate found; a review item was queued. Nothing merged.',
            };
        } catch (RateLimitedException $e) {
            $this->message = 'Rate limited; nothing stored. Try again later.';
        }
        $this->registryId = '';
        $this->company->refresh();
    }

    /** Phase N: watch/unwatch this company for new-job alerts. */
    public function toggleWatch(): void
    {
        $w = CompanyWatch::where('user_id', Auth::id())->where('company_id', $this->company->id)->first();
        if ($w) { $w->delete(); $this->message = __('Removed from your watched companies.'); }
        else { CompanyWatch::create(['user_id' => Auth::id(), 'company_id' => $this->company->id]); $this->message = __('Watching. You will get a daily alert when this company posts new jobs.'); }
    }

    public function render()
    {
        return view('livewire.candidate.company-detail', [
            'watching' => CompanyWatch::where('user_id', Auth::id())->where('company_id', $this->company->id)->exists(),
            'jobs' => $this->company->jobs()->where('status', 'active')->orderByDesc('published_at')->limit(50)->get(),
            'isAdmin' => Auth::user()?->hasRole('super_admin') ?? false,
        ]);
    }
}

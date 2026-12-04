<?php

namespace App\Livewire\Candidate;

use App\Models\Company;
use App\Models\CompanyReview;
use App\Models\CompanyWatch;
use App\Models\User;
use App\Services\Companies\CompaniesHouse;
use App\Services\Messaging\Messaging;
use App\Services\Companies\CompanyEnricher;
use App\Services\Companies\CompanyImporter;
use App\Services\Companies\FinlandPrh;
use App\Services\Companies\FranceAnnuaire;
use App\Services\Companies\NorwayBrreg;
use App\Services\Companies\SecEdgar;
use App\Services\Sources\RateLimitedException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * LinkedIn-style company page: header, follow, and Home / About / Jobs / People tabs.
 * Every number here is a real query; a section with nothing behind it says so instead of inventing rows.
 */
#[Layout('layouts.app')]
class CompanyDetail extends Component
{
    public Company $company;

    #[Url(as: 'tab')]
    public string $tab = 'home';

    public ?string $message = null;
    public string $registryId = '';
    public int $rating = 0;
    public string $reviewTitle = '';
    public string $reviewBody = '';

    private const TABS = ['home', 'about', 'posts', 'jobs', 'people', 'reviews'];

    public function mount(Company $company): void
    {
        $this->company = $company;

        // An existing review fills the form, so "Edit your review" shows what is actually saved.
        if (Auth::check() && ($mine = CompanyReview::where('company_id', $company->id)->where('user_id', Auth::id())->first())) {
            $this->rating = (int) $mine->rating;
            $this->reviewTitle = (string) $mine->title;
            $this->reviewBody = (string) $mine->body;
        }
        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'home';
        }
    }

    public function setTab(string $tab): void
    {
        $this->tab = in_array($tab, self::TABS, true) ? $tab : 'home';
    }

    /** Follow = the Phase N watch relation, so a company has one follower list, not two. */
    public function toggleWatch(): void
    {
        $w = CompanyWatch::where('user_id', Auth::id())->where('company_id', $this->company->id)->first();
        if ($w) {
            $w->delete();
            $this->message = __('You no longer follow this company.');
        } else {
            CompanyWatch::create(['user_id' => Auth::id(), 'company_id' => $this->company->id]);
            $this->message = __('Following. You get a daily alert when this company posts new jobs.');
        }
    }

    /** Opens (or reuses) a direct thread with the person who speaks for this company. */
    public function messageEmployer(): void
    {
        $employer = Messaging::employerUserFor($this->company->id);
        if (! $employer) {
            $this->message = __('This company has no employer account on the site yet, so there is nobody to message.');

            return;
        }
        if ((int) $employer->id === (int) Auth::id()) {
            $this->message = __('You manage this company.');

            return;
        }
        $c = Messaging::start(Auth::user(), $employer, $this->company->id);
        $this->redirect(route('messages', ['c' => $c->id]));
    }

    /** People who list this company on their profile and made that profile public. */
    private function people()
    {
        $names = array_values(array_filter(array_unique(array_map(
            fn ($n) => mb_strtolower(trim((string) $n)),
            [$this->company->name, $this->company->legal_name]
        ))));

        return User::query()
            ->where('profile_public', true)
            ->whereNotNull('profile_slug')
            ->whereHas('candidateProfile.experiences', function ($q) use ($names) {
                $q->where(function ($inner) use ($names) {
                    foreach ($names as $n) {
                        $inner->orWhereRaw('LOWER(TRIM(company)) = ?', [$n]);
                    }
                });
            })
            ->with('candidateProfile')
            ->limit(24)
            ->get();
    }

    private function similarCompanies()
    {
        $q = Company::query()->whereKeyNot($this->company->id);
        if (filled($this->company->industry)) {
            $q->whereRaw('LOWER(industry) = ?', [mb_strtolower($this->company->industry)]);
        } elseif (filled($this->company->country)) {
            $q->where('country', $this->company->country);
        } else {
            return collect();
        }

        return $q->withCount(['jobs as open_jobs_count' => fn ($j) => $j->where('status', 'active')])
            ->orderByDesc('open_jobs_count')->limit(5)->get();
    }

    /** Admin-only manual lookup. One real request to the chosen public API. */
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

    /** Admin-only: import/attach a registry record to THIS company via the dedup ladder. One real request. */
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

    /** Phase REV1: write (or replace) your own review of this company. */
    public function submitReview(): void
    {
        abort_unless(Auth::check(), 403);
        abort_unless(CompanyReview::eligible(Auth::user(), $this->company), 403);

        $this->validate([
            'rating' => 'required|integer|min:1|max:5',
            'reviewTitle' => 'nullable|string|max:150',
            'reviewBody' => 'required|string|min:20|max:2000',
        ]);

        CompanyReview::updateOrCreate(
            ['company_id' => $this->company->id, 'user_id' => Auth::id()],
            ['rating' => $this->rating, 'title' => $this->reviewTitle !== '' ? $this->reviewTitle : null, 'body' => trim($this->reviewBody)]
        );

        $this->reset('rating', 'reviewTitle', 'reviewBody');
        $this->message = __('Review saved.');
    }

    public function render()
    {
        $people = $this->people();
        $openJobs = $this->company->activeJobsCount();

        return view('livewire.candidate.company-detail', [
            'watching' => Auth::check() && CompanyWatch::where('user_id', Auth::id())->where('company_id', $this->company->id)->exists(),
            'followerCount' => $this->company->followerCount(),
            'openJobsCount' => $openJobs,
            'people' => $people,
            'peopleCount' => $people->count(),
            'similar' => $this->tab === 'home' ? $this->similarCompanies() : collect(),
            'jobs' => in_array($this->tab, ['home', 'jobs'], true)
                ? $this->company->jobs()->where('status', 'active')->orderByDesc('published_at')->limit($this->tab === 'home' ? 3 : 50)->get()
                : collect(),
            'posts' => $this->tab === 'posts'
                ? \App\Models\Post::companyPosts()->where('company_id', $this->company->id)->whereNull('hidden_at')->with(['user.candidateProfile', 'media'])->latest()->limit(30)->get()
                : collect(),
            'postCount' => \App\Models\Post::companyPosts()->where('company_id', $this->company->id)->whereNull('hidden_at')->count(),
            'reviews' => $this->tab === 'reviews'
                ? CompanyReview::where('company_id', $this->company->id)->with('user.candidateProfile')->latest()->limit(50)->get()
                : collect(),
            'reviewCount' => CompanyReview::where('company_id', $this->company->id)->count(),
            'reviewAverage' => CompanyReview::where('company_id', $this->company->id)->avg('rating'),
            'canReview' => Auth::check() && CompanyReview::eligible(Auth::user(), $this->company),
            'myReview' => Auth::check() ? CompanyReview::where('company_id', $this->company->id)->where('user_id', Auth::id())->first() : null,
            'isAdmin' => Auth::user()?->hasRole('super_admin') ?? false,
            'isOwner' => Auth::check() && (int) $this->company->owner_user_id === (int) Auth::id(),
            'employerUser' => Auth::check() ? Messaging::employerUserFor($this->company->id) : null,
            'logoUrl' => $this->company->logo_path ? Storage::disk('public')->url($this->company->logo_path) : null,
            'coverUrl' => $this->company->cover_path ? Storage::disk('public')->url($this->company->cover_path) : null,
        ]);
    }
}

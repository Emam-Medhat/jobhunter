<?php

namespace App\Livewire\Candidate;

use App\Models\Company;
use App\Services\Companies\CompanyEnricher;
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

    public function render()
    {
        return view('livewire.candidate.company-detail', [
            'jobs' => $this->company->jobs()->where('status', 'active')->orderByDesc('published_at')->limit(50)->get(),
            'isAdmin' => Auth::user()?->hasRole('super_admin') ?? false,
        ]);
    }
}

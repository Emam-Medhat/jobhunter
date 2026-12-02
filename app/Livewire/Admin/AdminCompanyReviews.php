<?php

namespace App\Livewire\Admin;

use App\Models\CompanyEnrichmentReview;
use App\Services\Companies\CompanyEnricher;
use App\Services\Sources\RateLimitedException;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class AdminCompanyReviews extends Component
{
    public ?string $message = null;

    private function pending(int $id): CompanyEnrichmentReview
    {
        abort_unless(\Illuminate\Support\Facades\Auth::user()?->isStaff(), 403);   // route middleware is the first gate; this is the second

        return CompanyEnrichmentReview::where('status', 'pending')->findOrFail($id);
    }

    /** Applies the admin's pick: one real request to fetch that exact entity. */
    public function useCandidate(int $id, string $entityId): void
    {
        $r = $this->pending($id);
        abort_unless(collect($r->candidates)->contains(fn ($c) => ($c['qid'] ?? $c['lei'] ?? null) === $entityId), 422);
        try {
            CompanyEnricher::enrichWithId($r->company, $r->source, $entityId);
            $this->message = 'Applied to '.$r->company->name.'.';
        } catch (RateLimitedException) {
            $this->message = 'Rate limited; nothing stored. Try again later.';
        }
    }

    public function dismiss(int $id): void
    {
        $this->pending($id)->forceFill(['status' => 'dismissed', 'resolved_at' => now()])->save();
        $this->message = 'Dismissed. The company keeps only the data it already had.';
    }

    public function render()
    {
        return view('livewire.admin.company-reviews', [
            'pending' => CompanyEnrichmentReview::with('company')->where('status', 'pending')->orderBy('id')->get(),
            'done' => CompanyEnrichmentReview::with('company')->where('status', '!=', 'pending')->orderByDesc('id')->limit(10)->get(),
        ]);
    }
}

<?php

use App\Models\Application;
use App\Models\Job;
use App\Models\SavedSearch;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Phase O: read-only personal API. Personal access tokens (Sanctum), GET endpoints only.
 * A token can only ever read its owner's own data; job reads expose only active postings.
 */
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', fn (Request $r) => [
        'name' => $r->user()->name, 'email' => $r->user()->email,
        'locale' => $r->user()->locale, 'theme' => $r->user()->theme,
    ]);

    Route::get('/applications', fn (Request $r) => Application::where('user_id', $r->user()->id)
        ->orderByDesc('id')->limit(100)->get()
        ->map(fn ($a) => [
            'id' => $a->id, 'title' => $a->title, 'company' => $a->company_name, 'stage' => $a->stage,
            'applied_at' => $a->applied_at?->toDateString(), 'next_action' => $a->next_action,
            'next_action_at' => $a->next_action_at?->toDateString(), 'url' => $a->url,
        ])->values());

    Route::get('/saved-searches', fn (Request $r) => SavedSearch::where('user_id', $r->user()->id)
        ->orderBy('name')->get()
        ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'filters' => $s->filters, 'frequency' => $s->frequency])->values());

    Route::get('/jobs/{job}', function (Request $r, Job $job) {
        abort_unless($job->status === 'active', 404);
        // Himalayas forbids passing its jobs on to third parties, so a job only they supply is not served through the API.
        abort_if(\App\Models\SourceJobRecord::where('job_id', $job->id)->exists() && ! \App\Models\SourceJobRecord::where('job_id', $job->id)->whereHas('source', fn ($q) => $q->where('redistributable', true))->exists(), 404);

        return [
            'id' => $job->id, 'title' => $job->title, 'company' => $job->company_name,
            'location' => $job->location, 'country' => $job->country, 'city' => $job->city,
            'workplace_type' => $job->workplace_type, 'employment_type' => $job->employment_type,
            'experience_level' => $job->experience_level,
            'salary_min' => $job->salary_min, 'salary_max' => $job->salary_max, 'salary_currency' => $job->salary_currency,
            'published_at' => $job->published_at?->toIso8601String(), 'application_url' => $job->application_url,
        ];
    });
});

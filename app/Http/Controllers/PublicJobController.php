<?php

namespace App\Http\Controllers;

use App\Models\Job;

/**
 * A logged-out job page, only for jobs whose every source allows public display (sources.public_visible, from each source's terms).
 * Attribution is the source name plus a link to the original listing. JobPosting JSON-LD is emitted only when every source of the job
 * has structured_data_allowed = true; today none does.
 */
class PublicJobController extends Controller
{
    private const EMPLOYMENT = ['full_time' => 'FULL_TIME', 'part_time' => 'PART_TIME', 'contract' => 'CONTRACTOR', 'internship' => 'INTERN', 'freelance' => 'CONTRACTOR'];

    public function show(Job $job)
    {
        abort_unless($job->status === 'active' && $job->posted_by_user_id === null, 404);   // expired jobs are removed (Himalayas terms)
        $records = $job->records()->with('source')->get();
        abort_if($records->isEmpty() || $records->contains(fn ($r) => ! $r->source?->public_visible), 404);

        $sources = $records->map(function ($r) {
            return [
                'name' => $r->source->name,
                'key' => $r->source->key,
                'url' => $r->original_url,
                'apply' => $r->application_url ?: $r->original_url,   // unchanged, as Himalayas requires
            ];
        })->unique('key')->values();

        $ld = $records->every(fn ($r) => $r->source->structured_data_allowed) ? $this->jsonLd($job) : null;

        return view('public.job', ['job' => $job, 'sources' => $sources, 'jsonLd' => $ld]);
    }

    /** Only real values: a field with no stored value is left out, never guessed. */
    private function jsonLd(Job $job): string
    {
        $d = ['@context' => 'https://schema.org', '@type' => 'JobPosting', 'title' => $job->title,
            'description' => trim(strip_tags((string) $job->description)) ?: $job->title,
            'hiringOrganization' => ['@type' => 'Organization', 'name' => $job->company_name]];
        if ($job->published_at) { $d['datePosted'] = $job->published_at->toDateString(); }
        if ($job->workplace_type === 'remote') { $d['jobLocationType'] = 'TELECOMMUTE'; }
        if ($job->location) { $d['jobLocation'] = ['@type' => 'Place', 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $job->location]]; }
        if (isset(self::EMPLOYMENT[$job->employment_type])) { $d['employmentType'] = self::EMPLOYMENT[$job->employment_type]; }

        return json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}

<?php

namespace App\Services\Sources;

use App\Models\Company;
use App\Models\Job;
use App\Models\Source;
use App\Models\SourceJobRecord;
use Illuminate\Support\Facades\DB;

class JobIngestor
{
    public const REQUIRED = ['external_id', 'title', 'company_name', 'application_url', 'original_url'];

    /** @return 'created'|'merged'|'updated' created=new job, merged=new source record attached to an existing job, updated=known record refreshed */
    public function ingest(Source $source, array $j): string
    {
        foreach (self::REQUIRED as $k) {
            if (blank($j[$k] ?? null)) {
                throw new \InvalidArgumentException("Missing field {$k}");
            }
        }
        $now = now();
        $place = Enricher::place($j['location'] ?? null);
        $fp = Normalizer::fingerprint($j['title'], $j['company_name'], $j['location'] ?? null);
        $canon = Normalizer::canonicalUrl($j['original_url']);

        return DB::transaction(function () use ($source, $j, $fp, $canon, $now, $place) {
            $company = Company::firstOrCreate(['normalized_name' => Normalizer::company($j['company_name'])], ['name' => $j['company_name']]);

            $record = SourceJobRecord::where('source_id', $source->id)->where('external_id', $j['external_id'])->first();
            // 1) our own record by source id, 2) the same canonical URL from any source, 3) the same normalised title, company and location.
            $job = $record?->job
                ?? ($canon ? SourceJobRecord::where('canonical_url', $canon)->first()?->job : null)
                ?? Job::withTrashed()->whereIn('fingerprint', Normalizer::fingerprintCandidates($j['title'], $j['company_name'], $j['location'] ?? null))->orderBy('first_discovered_at')->first();
            $result = ! $job ? 'created' : ($record ? 'updated' : 'merged');

            $attrs = [
                'title' => mb_substr($j['title'], 0, 255), 'normalized_title' => mb_substr(Normalizer::title($j['title']), 0, 255),
                'company_id' => $company->id, 'company_name' => $j['company_name'], 'location' => isset($j['location']) ? mb_substr($j['location'], 0, 255) : null,
                'country' => Enricher::normalizeCountry($j['country'] ?? null) ?? $place['country'], 'city' => $j['city'] ?? $place['city'], 'experience_level' => $j['experience_level'] ?? Enricher::experience($j['title']), 'workplace_type' => $j['workplace_type'] ?? null,
                'employment_type' => $j['employment_type'] ?? null, 'salary_min' => $j['salary_min'] ?? null,
                'salary_max' => $j['salary_max'] ?? null, 'salary_currency' => $j['salary_currency'] ?? null,
                'description' => $j['description'] ?? null, 'application_url' => mb_substr($j['application_url'], 0, 1000),
                'published_at' => $j['published_at'] ?? null, 'last_seen_at' => $now, 'status' => 'active', 'expired_at' => null,
            ];
            if ($job && $result === 'merged') {
                // Another feed carries a job we already hold: keep the earlier record's content and first-seen date, only mark it still live.
                $job->forceFill(['last_seen_at' => $now, 'status' => $job->status === 'expired' ? 'active' : $job->status, 'expired_at' => null])->save();
            } elseif ($job) {
                $job->fill($attrs)->save();
            } else {
                $job = Job::create($attrs + ['fingerprint' => $fp, 'first_discovered_at' => $now]);
            }

            if ($record) {
                $record->update(['job_id' => $job->id, 'canonical_url' => $canon, 'last_seen_at' => $now, 'raw_payload' => $j['raw'] ?? null, 'source_updated_at' => $j['updated_at'] ?? null]);
            } else {
                $record = SourceJobRecord::create([
                    'job_id' => $job->id, 'source_id' => $source->id, 'external_id' => $j['external_id'],
                    'original_url' => mb_substr($j['original_url'], 0, 1000), 'canonical_url' => $canon, 'application_url' => mb_substr($j['application_url'], 0, 1000),
                    'raw_payload' => $j['raw'] ?? null, 'source_published_at' => $j['published_at'] ?? null,
                    'source_updated_at' => $j['updated_at'] ?? null, 'first_seen_at' => $now, 'last_seen_at' => $now,
                ]);
                DB::table('duplicate_detection_logs')->insert([
                    'job_id' => $job->id, 'source_job_record_id' => $record->id,
                    'decision' => $result === 'created' ? 'new' : 'merged', 'reason' => $result === 'created' ? 'no match' : 'title, company and location or same URL',
                    'score' => $result === 'created' ? null : 100, 'created_at' => $now, 'updated_at' => $now,
                ]);
            }

            return $result;
        });
    }
}

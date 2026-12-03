<?php

namespace App\Services\Sources;

use App\Models\Job;
use App\Models\SourceJobRecord;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;

class MergeReverser
{
    /**
     * Separates one source record from a merged job into its own job.
     * The record keeps its id, external_id, urls, raw payload and source, so nothing is lost.
     * Merge history is kept: the original 'merged' log row stays and a 'reversed' row is added.
     * Later scans find the record by (source, external_id) and keep refreshing the separated job.
     */
    public function separate(SourceJobRecord $record, ?int $userId = null): Job
    {
        return DB::transaction(function () use ($record, $userId) {
            $job = Job::withTrashed()->lockForUpdate()->findOrFail($record->job_id);
            if ($job->records()->count() < 2) {
                throw new \DomainException('This job has only one source record, nothing to separate.');
            }
            $new = $job->replicate(['fingerprint']);
            $new->fingerprint = hash('sha256', $job->fingerprint.'|separated|'.$record->id);
            $new->save();
            $record->forceFill(['job_id' => $new->id, 'separated_at' => now()])->save();

            DB::table('duplicate_detection_logs')->insert([
                'job_id' => $new->id, 'source_job_record_id' => $record->id, 'decision' => 'reversed',
                'reason' => 'admin separated record from job '.$job->id, 'decided_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            AuditLogger::log('job.merge_reversed', $new, ['record_id' => $record->id, 'from_job_id' => $job->id]);

            return $new;
        });
    }
}

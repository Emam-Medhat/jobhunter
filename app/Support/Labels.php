<?php

namespace App\Support;

/**
 * One label set per stored status word. Views never print the stored word: they ask for the label, translated at view time.
 * A word that is not in the set shows "Unknown" instead of leaking the raw value.
 */
class Labels
{
    public const SETS = [
        'subscription' => ['active' => 'Active', 'canceled' => 'Canceled'],
        'invoice' => ['open' => 'Open', 'paid' => 'Paid', 'void' => 'Void'],
        'report' => ['open' => 'Open', 'hidden' => 'Hidden', 'dismissed' => 'Dismissed', 'deleted' => 'Deleted'],
        'verification' => ['pending' => 'Pending', 'approved' => 'Approved', 'rejected' => 'Rejected'],
        'scheduler' => ['finished' => 'Finished', 'failed' => 'Failed', 'skipped' => 'Skipped'],
        'run' => ['success' => 'Success', 'failure' => 'Failure', 'rate_limited' => 'Rate limited', 'skipped' => 'Skipped', 'running' => 'Running'],
        'review' => ['pending' => 'Pending', 'resolved' => 'Resolved', 'dismissed' => 'Dismissed', 'needs_review' => 'Needs review', 'enriched' => 'Enriched'],
        'ai' => ['ok' => 'Succeeded', 'failed' => 'Failed'],
        'ai_error' => ['not_configured' => 'Not configured', 'rate_limited' => 'Rate limited', 'transient' => 'Temporary error', 'permanent' => 'Permanent error', 'invalid_output' => 'Invalid output'],
        'english_level' => ['none' => 'None', 'basic' => 'Basic', 'intermediate' => 'Intermediate', 'advanced' => 'Advanced', 'fluent' => 'Fluent', 'native' => 'Native'],
        'remote_pref' => ['remote' => 'Remote', 'hybrid' => 'Hybrid', 'onsite' => 'Onsite', 'any' => 'Any'],
        'relocation' => ['yes' => 'Yes', 'no' => 'No', 'maybe' => 'Maybe'],
        'workplace' => ['remote' => 'Remote', 'hybrid' => 'Hybrid', 'onsite' => 'Onsite'],
        'employment' => ['full_time' => 'Full time', 'part_time' => 'Part time', 'contract' => 'Contract', 'freelance' => 'Freelance', 'internship' => 'Internship'],
        'experience' => ['internship' => 'Internship', 'junior' => 'Junior', 'mid' => 'Mid-level', 'senior' => 'Senior', 'lead' => 'Lead'],
        'job' => ['active' => 'Active', 'closed' => 'Closed', 'expired' => 'Expired'],
        'ai_status' => ['queued' => 'Queued', 'running' => 'Running', 'ok' => 'Succeeded', 'failed' => 'Failed', 'not_configured' => 'Not configured'],
        'interview_kind' => ['phone' => 'Phone', 'video' => 'Video call', 'onsite' => 'On site', 'take_home' => 'Take-home task'],
        'interview_outcome' => ['pending' => 'Pending', 'passed' => 'Passed', 'failed' => 'Failed', 'cancelled' => 'Cancelled'],
        'application_event' => ['created' => 'Created', 'stage_changed' => 'Stage changed'],
        'source' => ['active' => 'Active', 'expired' => 'Expired', 'finished' => 'Finished', 'pending' => 'Pending', 'pending_credentials' => 'Pending credentials', 'skipped' => 'Skipped', 'working' => 'Working'],
        'credentials' => ['not_required' => 'Not required', 'configured' => 'Configured', 'missing' => 'Missing'],
        'health' => ['database' => 'Database', 'queue' => 'Queue', 'scheduler' => 'Scheduler', 'storage' => 'Storage', 'mail' => 'Mail'],
        'moderation_type' => ['post' => 'Post', 'comment' => 'Comment', 'message' => 'Message'],
        'ai_feature' => \App\Services\Ai\Features\AiFeatures::LABELS,
        'review_source' => ['wikidata' => 'Wikidata', 'gleif' => 'GLEIF'],
    ];

    public static function label(string $set, ?string $value): string
    {
        $english = self::SETS[$set][(string) $value] ?? null;

        return $english === null ? __('Unknown') : __($english);
    }

    public static function yesNo(bool $v): string
    {
        return $v ? __('Yes') : __('No');
    }

    public static function stage(?string $stage): string
    {
        $english = \App\Models\Application::STAGES[(string) $stage] ?? null;

        return $english === null ? __('Unknown') : __($english);
    }
}

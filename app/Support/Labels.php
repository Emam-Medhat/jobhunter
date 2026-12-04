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

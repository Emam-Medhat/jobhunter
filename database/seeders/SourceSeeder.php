<?php

namespace Database\Seeders;

use App\Models\Source;
use Illuminate\Database\Seeder;

class SourceSeeder extends Seeder
{
    public function run(): void
    {
        $rows = [
            ['remotive', 'Remotive', 'pending_credentials', 360, 'Source: Remotive (remotive.com)', 'https://github.com/remotive-com/remote-jobs-api'],
            ['remoteok', 'Remote OK', 'pending_credentials', 360, 'Source: Remote OK (remoteok.com)', 'https://remoteok.com/api'],
            ['greenhouse', 'Greenhouse boards', 'pending_credentials', 360, null, 'https://developers.greenhouse.io/job-board.html'],
            ['lever', 'Lever postings', 'pending_credentials', 360, null, 'https://github.com/lever/postings-api'],
            ['usajobs', 'USAJOBS', 'pending_credentials', 360, null, 'https://developer.usajobs.gov/guides/authentication'],
            ['jooble', 'Jooble', 'pending_credentials', 360, null, 'https://help.jooble.org/en/support/solutions/articles/60001448238-rest-api-documentation'],
            ['adzuna', 'Adzuna', 'approval_required', 360, null, 'https://developer.adzuna.com/docs/terms_of_service'],
            ['eures', 'EURES', 'approval_required', 360, null, 'https://eures.europa.eu/eures-legal-notice_en'],
        ];
        foreach ($rows as [$key, $name, $status, $interval, $attr, $terms]) {
            // Never overwrites status/enabled of an existing row; "working" is only set by a verified real fetch.
            Source::firstOrCreate(['key' => $key], ['name' => $name, 'status' => $status, 'enabled' => false, 'poll_interval_minutes' => $interval, 'attribution_text' => $attr, 'terms_url' => $terms]);
        }
    }
}

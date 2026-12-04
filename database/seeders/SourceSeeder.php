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
            ['jobicy', 'Jobicy', 'pending_credentials', 360, 'Source: Jobicy (jobicy.com)', 'https://jobicy.com/jobs-rss-feed'],
            ['himalayas', 'Himalayas', 'pending_credentials', 360, 'Source: Himalayas (himalayas.app)', 'https://himalayas.app/api'],
            ['arbeitnow', 'Arbeitnow', 'pending_credentials', 360, 'Source: Arbeitnow (arbeitnow.com)', 'https://www.arbeitnow.com/blog/job-board-api'],
            ['greenhouse', 'Greenhouse boards', 'pending_credentials', 360, null, 'https://developers.greenhouse.io/job-board.html'],
            ['lever', 'Lever postings', 'pending_credentials', 360, null, 'https://github.com/lever/postings-api'],
            ['usajobs', 'USAJOBS', 'pending_credentials', 360, null, 'https://developer.usajobs.gov/guides/authentication'],
            ['jooble', 'Jooble', 'pending_credentials', 360, null, 'https://help.jooble.org/en/support/solutions/articles/60001448238-rest-api-documentation'],
            ['adzuna', 'Adzuna', 'approval_required', 360, null, 'https://developer.adzuna.com/docs/terms_of_service'],
            ['eures', 'EURES', 'approval_required', 360, null, 'https://eures.europa.eu/eures-legal-notice_en'],
        ];
        foreach ($rows as [$key, $name, $status, $interval, $attr, $terms]) {
            // Never overwrites status/enabled of an existing row; "working" is only set by a verified real fetch.
            $meta = [
                'remotive' => ['public_visible' => true, 'max_requests_per_day' => 4, 'limit_basis' => 'documented', 'limit_note' => 'Documented by Remotive: about 4 calls a day advised, more than 2 per minute is blocked. Data is delayed 24 hours.'],
                'remoteok' => ['public_visible' => true, 'max_requests_per_day' => 4, 'limit_basis' => 'internal', 'limit_note' => 'Remote OK publishes no numeric limit we could verify. 4 per day is our own conservative choice.'],
                'jobicy' => ['public_visible' => true, 'max_requests_per_day' => 4, 'limit_basis' => 'internal', 'limit_note' => 'Jobicy allows 30 requests per second per IP and asks for caching. 4 runs a day, one page at a time, is our own conservative choice. The API only returns jobs from the last 7 days.'],
                'himalayas' => ['public_visible' => true, 'max_requests_per_day' => 4, 'limit_basis' => 'internal', 'redistributable' => false, 'limit_note' => 'Himalayas publishes no numeric limit for keyless use. 4 runs a day of at most 10 pages is our own choice. Apply links stay as supplied, jobs are shown only inside this app.'],
                'greenhouse' => ['max_requests_per_day' => 96, 'limit_basis' => 'internal', 'limit_note' => 'Public board API, no numeric limit verified. Our own choice.'],
                'lever' => ['max_requests_per_day' => 96, 'limit_basis' => 'internal', 'limit_note' => 'Public postings API, no numeric limit verified. Our own choice.'],
                'usajobs' => ['limit_basis' => 'internal', 'limit_note' => 'Numeric limit not verified. Needs the user\'s registered key.', 'credentials_status' => 'missing'],
                'jooble' => ['limit_basis' => 'internal', 'limit_note' => 'Numeric limit not verified. Needs the user\'s registered key.', 'credentials_status' => 'missing'],
            ][$key] ?? ['limit_basis' => 'internal'];
            Source::firstOrCreate(['key' => $key], ['name' => $name, 'status' => $status, 'enabled' => false, 'poll_interval_minutes' => $interval, 'attribution_text' => $attr, 'terms_url' => $terms] + $meta);
        }
    }
}

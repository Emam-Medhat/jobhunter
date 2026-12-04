<?php

namespace App\Services\Sources\Adapters;

use App\Services\Sources\SourceAdapter;
use App\Services\Sources\SourceHttp;

/**
 * Arbeitnow's free public job board API.
 *
 * Their own terms travel in the response: free to use, do not abuse it, they appreciate a link back, and commercial use
 * needs their agreement first. The source ships disabled and credits them through the source attribution text.
 * The API returns the Arbeitnow job page rather than the employer's own form, so applying is one click through their page.
 */
class ArbeitnowAdapter implements SourceAdapter
{
    public const BASE = 'https://www.arbeitnow.com/api/job-board-api';

    public const MAX_PAGES = 2;

    public function key(): string { return 'arbeitnow'; }

    public function fetch(): iterable
    {
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            $res = SourceHttp::get(self::BASE.'?page='.$page);
            $payload = $res->json() ?? [];
            $rows = $payload['data'] ?? [];
            if (! is_array($rows) || $rows === []) {
                return;
            }

            foreach ($rows as $r) {
                $url = (string) ($r['url'] ?? '');
                if ($url === '' || empty($r['title']) || empty($r['company_name'])) {
                    continue;
                }
                $types = is_array($r['job_types'] ?? null) ? $r['job_types'] : [];

                yield [
                    'external_id' => (string) ($r['slug'] ?? md5($url)),
                    'title' => (string) $r['title'],
                    'company_name' => (string) $r['company_name'],
                    'location' => $r['location'] ?? null,
                    'workplace_type' => ! empty($r['remote']) ? 'remote' : null,
                    'employment_type' => \App\Services\Sources\Normalizer::employmentType($types[0] ?? null),
                    'salary_min' => null,
                    'salary_max' => null,
                    'salary_currency' => null,
                    'description' => $r['description'] ?? null,
                    'application_url' => $url,
                    'original_url' => $url,
                    'published_at' => ! empty($r['created_at']) ? \Carbon\Carbon::createFromTimestampUTC((int) $r['created_at']) : null,
                    'raw' => ['tags' => $r['tags'] ?? [], 'job_types' => $types],
                ];
            }

            if (empty($payload['links']['next'])) {
                return;
            }
        }
    }
}

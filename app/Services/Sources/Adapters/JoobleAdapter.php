<?php

namespace App\Services\Sources\Adapters;

use App\Services\Sources\SourceAdapter;
use App\Services\Sources\SourceHttp;

/**
 * Jooble REST API. Disabled until the user registers a key supplied through the server environment.
 * Request/response mapping follows the public docs and is UNVERIFIED against the live API (no key yet).
 * Jooble terms were only partly read: attribution and original links are kept, and the full terms still need review.
 */
class JoobleAdapter implements SourceAdapter
{
    public function __construct(private ?string $key, private string $keywords = '', private string $location = '', private int $pages = 1) {}

    public static function configured(): bool
    {
        return \App\Services\Sources\SourceCredentials::complete('jooble');
    }

    public function key(): string { return 'jooble'; }

    public function fetch(): iterable
    {
        if (blank($this->key)) {
            throw new \RuntimeException('Jooble credentials are not configured');
        }
        for ($page = 1; $page <= $this->pages; $page++) {
            $res = SourceHttp::postJson('https://jooble.org/api/'.$this->key, ['keywords' => $this->keywords, 'location' => $this->location, 'page' => $page]);
            $jobs = $res->json('jobs') ?? [];
            foreach ($jobs as $r) {
                [$min, $max] = \App\Services\Sources\Normalizer::salary($r['salary'] ?? null);
                yield [
                    'external_id' => (string) ($r['id'] ?? ''), 'title' => $r['title'] ?? '', 'company_name' => $r['company'] ?? '',
                    'location' => $r['location'] ?? null, 'employment_type' => \App\Services\Sources\Normalizer::employmentType($r['type'] ?? null),
                    'salary_min' => $min, 'salary_max' => $max, 'description' => $r['snippet'] ?? null,
                    'application_url' => $r['link'] ?? '', 'original_url' => $r['link'] ?? '',
                    'published_at' => ! empty($r['updated']) ? \Carbon\Carbon::parse($r['updated']) : null,
                    'raw' => ['origin' => $r['source'] ?? null],
                ];
            }
            if (! $jobs) { break; }
        }
    }
}

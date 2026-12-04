<?php

namespace App\Services\Sources\Adapters;

use App\Services\Sources\Normalizer;
use App\Services\Sources\SourceAdapter;
use App\Services\Sources\SourceHttp;
use Carbon\Carbon;

/**
 * Jobicy public Jobs API (https://jobicy.com/jobs-rss-feed). No key. Terms allow storing and display with credit to Jobicy
 * and apply links that stay on the Jobicy listing page, which is exactly what `url` carries on the free API.
 */
class JobicyAdapter implements SourceAdapter
{
    public function __construct(private int $pages = 3, private int $pageSize = 100, private int $gapMs = 1000) {}

    public function key(): string { return 'jobicy'; }

    public function fetch(): iterable
    {
        $cursor = null;
        for ($i = 0; $i < $this->pages; $i++) {
            $res = SourceHttp::get('https://jobicy.com/api/jobs', array_filter(['count' => $this->pageSize, 'cursor' => $cursor]));
            if ($res->json('success') === false) {
                throw new \RuntimeException('Jobicy error: '.mb_substr((string) $res->json('error'), 0, 200));
            }
            foreach ($res->json('jobs') ?? [] as $r) {
                if (empty($r['id']) || empty($r['url'])) { continue; }
                $yearly = in_array(strtolower((string) ($r['salaryPeriod'] ?? '')), ['yearly', 'annual', ''], true);
                $min = $yearly && ! empty($r['salaryMin']) ? (int) $r['salaryMin'] : null;
                $max = $yearly && ! empty($r['salaryMax']) ? (int) $r['salaryMax'] : null;
                $geo = trim((string) ($r['jobGeo'] ?? ''));
                yield [
                    'external_id' => (string) $r['id'], 'title' => $r['jobTitle'] ?? '', 'company_name' => $r['companyName'] ?? '',
                    'location' => $geo !== '' ? $geo : 'Worldwide', 'workplace_type' => 'remote',
                    'employment_type' => Normalizer::employmentType(is_array($r['jobType'] ?? null) ? ($r['jobType'][0] ?? null) : ($r['jobType'] ?? null)),
                    'salary_min' => $min, 'salary_max' => $max, 'salary_currency' => ($min || $max) ? ($r['salaryCurrency'] ?? null) : null,
                    'description' => $r['jobDescription'] ?? ($r['jobExcerpt'] ?? null), 'application_url' => $r['url'], 'original_url' => $r['url'],
                    'published_at' => ! empty($r['pubDate']) ? Carbon::parse($r['pubDate'])->utc() : null,
                    'raw' => ['industry' => $r['jobIndustry'] ?? null, 'level' => $r['jobLevel'] ?? null, 'expiry' => $r['expiryDate'] ?? null],
                ];
            }
            $cursor = $res->json('nextCursor');
            if (! $cursor || ! $res->json('hasMore')) { return; }
            if ($this->gapMs > 0) { usleep($this->gapMs * 1000); }
        }
    }
}

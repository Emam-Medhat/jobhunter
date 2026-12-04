<?php

namespace App\Services\Sources\Adapters;

use App\Services\Sources\Normalizer;
use App\Services\Sources\SourceAdapter;
use App\Services\Sources\SourceHttp;
use Carbon\Carbon;

/**
 * Himalayas public Remote Jobs API (https://himalayas.app/api, API terms clause 113). No key.
 * Conditions kept: every apply link is the supplied applicationLink, unchanged; Himalayas is named as the source with a link;
 * jobs are shown only inside this app (the source row is marked not redistributable, so our personal API hides them);
 * expired jobs are skipped here and the stale-job expirer closes the rest.
 */
class HimalayasAdapter implements SourceAdapter
{
    public int $pagesFetched = 0;
    public int $expiredSkipped = 0;
    public bool $finished = false;   // the feed ran out (no nextCursor)
    /** @var null|callable(?string $nextCursor, int $pagesFetched, int $expiredSkipped): void */
    private $onPage;

    public function __construct(private int $pages = 10, private int $gapMs = 1000, private ?string $startCursor = null, ?callable $onPage = null)
    {
        $this->onPage = $onPage;
    }

    public function key(): string { return 'himalayas'; }

    public function fetch(): iterable
    {
        $cursor = $this->startCursor;
        for ($i = 0; $i < $this->pages; $i++) {
            $res = SourceHttp::get('https://himalayas.app/jobs/api', array_filter(['limit' => 20, 'cursor' => $cursor]));
            foreach ($res->json('jobs') ?? [] as $r) {
                $link = $r['applicationLink'] ?? null;
                $guid = $r['guid'] ?? $link;
                if (empty($link) || empty($guid)) { continue; }
                if (! empty($r['expiryDate']) && (int) $r['expiryDate'] < time()) { $this->expiredSkipped++; continue; }
                $annual = in_array(strtolower((string) ($r['salaryPeriod'] ?? 'annual')), ['annual', ''], true) && ! empty($r['currency']);
                $min = $annual && ! empty($r['minSalary']) ? (int) $r['minSalary'] : null;
                $max = $annual && ! empty($r['maxSalary']) ? (int) $r['maxSalary'] : null;
                $countries = array_values(array_filter((array) ($r['locationRestrictions'] ?? [])));
                yield [
                    'external_id' => (string) $guid, 'title' => $r['title'] ?? '', 'company_name' => $r['companyName'] ?? '',
                    'location' => $countries ? implode(', ', array_slice($countries, 0, 5)) : 'Worldwide', 'workplace_type' => 'remote',
                    'employment_type' => Normalizer::employmentType($r['employmentType'] ?? null),
                    'salary_min' => $min, 'salary_max' => $max, 'salary_currency' => ($min || $max) ? $r['currency'] : null,
                    'description' => $r['description'] ?? ($r['excerpt'] ?? null),
                    'application_url' => $link, 'original_url' => str_starts_with((string) $guid, 'http') ? $guid : $link,
                    'published_at' => ! empty($r['pubDate']) ? Carbon::createFromTimestampUTC((int) $r['pubDate']) : null,   // Himalayas sends the last-updated time
                    'raw' => ['categories' => $r['categories'] ?? [], 'seniority' => $r['seniority'] ?? null, 'expiry' => $r['expiryDate'] ?? null],
                ];
            }
            $cursor = $res->json('nextCursor');
            $this->pagesFetched++;
            if ($this->onPage) { ($this->onPage)($cursor ?: null, $this->pagesFetched, $this->expiredSkipped); }   // runs after every job of the page was ingested
            if (! $cursor) { $this->finished = true; return; }
            if ($this->gapMs > 0) { usleep($this->gapMs * 1000); }
        }
    }
}

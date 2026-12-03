<?php

namespace App\Services\Sources\Adapters;

use App\Models\CompanyCareerPage;
use App\Services\Sources\Normalizer;
use App\Services\Sources\SourceAdapter;
use App\Services\Sources\SourceHttp;

/** Generic Lever postings adapter. Slugs are case-sensitive. Uses the EU host when the page says so. */
class LeverAdapter implements SourceAdapter
{
    /** @param CompanyCareerPage[] $pages */
    public function __construct(private array $pages, private int $gapSeconds = 2) {}

    public function key(): string { return 'lever'; }

    public function fetch(): iterable
    {
        foreach ($this->pages as $i => $page) {
            if (! $page->approved) {
                throw new \LogicException("Board {$page->board_slug} is not approved");
            }
            if ($i > 0 && $this->gapSeconds > 0) { sleep($this->gapSeconds); }
            $slug = $page->board_slug;
            $host = $page->api_host ?: 'api.lever.co';
            $res = SourceHttp::get("https://{$host}/v0/postings/{$slug}", ['mode' => 'json']);
            foreach ($res->json() ?? [] as $r) {
                $c = $r['categories'] ?? [];
                $wt = strtolower((string) ($r['workplaceType'] ?? ''));
                yield [
                    'external_id' => $slug.':'.$r['id'], 'title' => $r['text'] ?? '', 'company_name' => $page->company?->name ?? $slug,
                    'location' => $c['location'] ?? null, 'country' => $r['country'] ?? null,
                    'workplace_type' => in_array($wt, ['remote', 'hybrid', 'onsite'], true) ? $wt : null,
                    'employment_type' => Normalizer::employmentType($c['commitment'] ?? null),
                    'description' => $r['descriptionPlain'] ?? null,
                    'application_url' => $r['applyUrl'] ?? ($r['hostedUrl'] ?? ''), 'original_url' => $r['hostedUrl'] ?? '',
                    'published_at' => ! empty($r['createdAt']) ? \Carbon\Carbon::createFromTimestampMsUTC((int) $r['createdAt']) : null,
                    'raw' => ['board' => $slug, 'team' => $c['team'] ?? null],
                ];
            }
            $page->forceFill(['last_fetched_at' => now()])->save();
        }
    }
}

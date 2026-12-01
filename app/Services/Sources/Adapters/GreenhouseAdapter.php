<?php

namespace App\Services\Sources\Adapters;

use App\Models\CompanyCareerPage;
use App\Services\Sources\SourceAdapter;
use App\Services\Sources\SourceHttp;

/** Generic Greenhouse job board adapter. Fetches only boards that are approved by the user. */
class GreenhouseAdapter implements SourceAdapter
{
    /** @param CompanyCareerPage[] $pages */
    public function __construct(private array $pages, private int $gapSeconds = 2) {}

    public function key(): string { return 'greenhouse'; }

    public function fetch(): iterable
    {
        foreach ($this->pages as $i => $page) {
            if (! $page->approved) {
                throw new \LogicException("Board {$page->board_slug} is not approved");
            }
            if ($i > 0 && $this->gapSeconds > 0) { sleep($this->gapSeconds); }
            $slug = $page->board_slug;
            $res = SourceHttp::get("https://boards-api.greenhouse.io/v1/boards/{$slug}/jobs", ['content' => 'true']);
            foreach ($res->json('jobs') ?? [] as $r) {
                $loc = $r['location']['name'] ?? null;
                yield [
                    'external_id' => $slug.':'.$r['id'], 'title' => $r['title'] ?? '', 'company_name' => $r['company_name'] ?? ($page->company?->name ?? $slug),
                    'location' => $loc, 'workplace_type' => stripos((string) $loc, 'remote') !== false ? 'remote' : null, 'employment_type' => null,
                    'description' => isset($r['content']) ? html_entity_decode($r['content']) : null,
                    'application_url' => $r['absolute_url'] ?? '', 'original_url' => $r['absolute_url'] ?? '',
                    'published_at' => ! empty($r['first_published']) ? \Carbon\Carbon::parse($r['first_published']) : null,
                    'updated_at' => ! empty($r['updated_at']) ? \Carbon\Carbon::parse($r['updated_at']) : null,
                    'raw' => ['board' => $slug, 'departments' => array_column($r['departments'] ?? [], 'name')],
                ];
            }
            $page->forceFill(['last_fetched_at' => now()])->save();
        }
    }
}

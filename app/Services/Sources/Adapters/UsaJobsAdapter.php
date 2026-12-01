<?php

namespace App\Services\Sources\Adapters;

use App\Services\Sources\SourceAdapter;
use App\Services\Sources\SourceHttp;

/**
 * USAJOBS official API. Disabled until the user registers a key and it is supplied through the server environment.
 * Response mapping follows the public docs and is UNVERIFIED against the live API (no key yet).
 */
class UsaJobsAdapter implements SourceAdapter
{
    public function __construct(private ?string $key, private ?string $email, private string $keyword = '', private int $pages = 1) {}

    public static function configured(): bool
    {
        return filled(config('services.usajobs.key')) && filled(config('services.usajobs.email'));
    }

    public function key(): string { return 'usajobs'; }

    public function fetch(): iterable
    {
        if (blank($this->key) || blank($this->email)) {
            throw new \RuntimeException('USAJOBS credentials are not configured');
        }
        for ($page = 1; $page <= $this->pages; $page++) {
            $res = SourceHttp::get('https://data.usajobs.gov/api/search', array_filter(['Keyword' => $this->keyword, 'ResultsPerPage' => 100, 'Page' => $page]),
                ['Host' => 'data.usajobs.gov', 'User-Agent' => $this->email, 'Authorization-Key' => $this->key]);
            $items = $res->json('SearchResult.SearchResultItems') ?? [];
            foreach ($items as $it) {
                $d = $it['MatchedObjectDescriptor'] ?? [];
                $pay = $d['PositionRemuneration'][0] ?? [];
                yield [
                    'external_id' => (string) ($it['MatchedObjectId'] ?? $d['PositionID'] ?? ''), 'title' => $d['PositionTitle'] ?? '',
                    'company_name' => $d['OrganizationName'] ?? '', 'location' => $d['PositionLocationDisplay'] ?? null, 'country' => 'US',
                    'workplace_type' => null, 'employment_type' => null,
                    'salary_min' => isset($pay['MinimumRange']) ? (int) $pay['MinimumRange'] : null, 'salary_max' => isset($pay['MaximumRange']) ? (int) $pay['MaximumRange'] : null,
                    'salary_currency' => isset($pay['MinimumRange']) ? 'USD' : null,
                    'description' => $d['UserArea']['Details']['JobSummary'] ?? ($d['QualificationSummary'] ?? null),
                    'application_url' => $d['ApplyURI'][0] ?? ($d['PositionURI'] ?? ''), 'original_url' => $d['PositionURI'] ?? '',
                    'published_at' => ! empty($d['PublicationStartDate']) ? \Carbon\Carbon::parse($d['PublicationStartDate']) : null,
                    'raw' => ['position_id' => $d['PositionID'] ?? null],
                ];
            }
            if (count($items) < 100) { break; }
        }
    }
}

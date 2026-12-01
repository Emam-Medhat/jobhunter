<?php

namespace App\Services\Sources\Adapters;

use App\Services\Sources\Normalizer;
use App\Services\Sources\SourceAdapter;
use Illuminate\Support\Facades\Http;

class RemotiveAdapter implements SourceAdapter
{
    public function __construct(private int $limit = 0, private string $category = '') {}

    public function key(): string { return 'remotive'; }

    public function fetch(): iterable
    {
        $q = array_filter(['limit' => $this->limit ?: null, 'category' => $this->category ?: null]);
        $res = Http::acceptJson()->withUserAgent('GlobalJobHunter/0.1')->timeout(30)->retry(3, 2000, throw: false)->get('https://remotive.com/api/remote-jobs', $q);
        $res->throw();
        foreach ($res->json('jobs') ?? [] as $r) {
            [$min, $max] = Normalizer::salary($r['salary'] ?? null);
            yield [
                'external_id' => (string) $r['id'], 'title' => $r['title'] ?? '', 'company_name' => $r['company_name'] ?? '',
                'location' => $r['candidate_required_location'] ?? null, 'workplace_type' => 'remote',
                'employment_type' => Normalizer::employmentType($r['job_type'] ?? null),
                'salary_min' => $min, 'salary_max' => $max, 'salary_currency' => $min ? 'USD' : null,
                'description' => $r['description'] ?? null, 'application_url' => $r['url'] ?? '', 'original_url' => $r['url'] ?? '',
                'published_at' => ! empty($r['publication_date']) ? \Carbon\Carbon::parse($r['publication_date'], 'UTC') : null,
                'raw' => ['category' => $r['category'] ?? null, 'salary_text' => $r['salary'] ?? null],
            ];
        }
    }
}

<?php

namespace App\Services\Sources\Adapters;

use App\Services\Sources\SourceAdapter;
use Illuminate\Support\Facades\Http;

class RemoteOkAdapter implements SourceAdapter
{
    public function key(): string { return 'remoteok'; }

    public function fetch(): iterable
    {
        $res = \App\Services\Sources\SourceHttp::get('https://remoteok.com/api');
        foreach ($res->json() ?? [] as $r) {
            if (! isset($r['id'])) { continue; } // first element is the legal notice
            $min = ! empty($r['salary_min']) ? (int) $r['salary_min'] : null;
            $max = ! empty($r['salary_max']) ? (int) $r['salary_max'] : null;
            yield [
                'external_id' => (string) $r['id'], 'title' => $r['position'] ?? '', 'company_name' => $r['company'] ?? '',
                'location' => $r['location'] ?? null, 'workplace_type' => 'remote', 'employment_type' => null,
                'salary_min' => $min ?: null, 'salary_max' => $max ?: null, 'salary_currency' => ($min || $max) ? 'USD' : null,
                'description' => $r['description'] ?? null, 'application_url' => $r['url'] ?? ($r['apply_url'] ?? ''), 'original_url' => $r['url'] ?? ($r['apply_url'] ?? ''),
                'published_at' => ! empty($r['epoch']) ? \Carbon\Carbon::createFromTimestampUTC((int) $r['epoch']) : null,
                'raw' => ['tags' => $r['tags'] ?? []],
            ];
        }
    }
}

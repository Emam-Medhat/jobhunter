<?php

use App\Services\Sources\Adapters\ArbeitnowAdapter;
use Illuminate\Support\Facades\Http;

function arbeitnowPage(array $rows, bool $next = false): array
{
    return [
        'data' => $rows,
        'links' => $next ? ['next' => 'https://www.arbeitnow.com/api/job-board-api?page=2'] : ['next' => null],
        'meta' => ['current_page' => 1, 'per_page' => 300],
    ];
}

it('maps an Arbeitnow row onto our job fields', function () {
    Http::fake(['www.arbeitnow.com/*' => Http::response(arbeitnowPage([[
        'slug' => 'remote-data-engineer-123',
        'company_name' => 'Joko',
        'title' => 'Data Engineer',
        'description' => '<p>Build things</p>',
        'remote' => true,
        'url' => 'https://www.arbeitnow.com/jobs/companies/joko/remote-data-engineer-123',
        'location' => 'Remote',
        'job_types' => ['Full Time'],
        'tags' => ['Data'],
        'created_at' => 1796355783,
    ]]))]);

    $rows = iterator_to_array((new ArbeitnowAdapter)->fetch(), false);

    expect($rows)->toHaveCount(1);
    expect($rows[0]['external_id'])->toBe('remote-data-engineer-123');
    expect($rows[0]['title'])->toBe('Data Engineer');
    expect($rows[0]['company_name'])->toBe('Joko');
    expect($rows[0]['workplace_type'])->toBe('remote');
    expect($rows[0]['employment_type'])->toBe('Full Time');
    expect($rows[0]['application_url'])->toBe('https://www.arbeitnow.com/jobs/companies/joko/remote-data-engineer-123');
    expect($rows[0]['published_at'])->not->toBeNull();
    expect($rows[0]['salary_min'])->toBeNull();   // the feed carries no salary, so we never invent one
});

it('skips rows without a url, a title or a company', function () {
    Http::fake(['www.arbeitnow.com/*' => Http::response(arbeitnowPage([
        ['slug' => 'a', 'company_name' => 'X', 'title' => '', 'url' => 'https://example.test/a'],
        ['slug' => 'b', 'company_name' => '', 'title' => 'T', 'url' => 'https://example.test/b'],
        ['slug' => 'c', 'company_name' => 'X', 'title' => 'T', 'url' => ''],
    ]))]);

    expect(iterator_to_array((new ArbeitnowAdapter)->fetch(), false))->toBe([]);
});

it('stops at the page cap instead of walking the whole feed', function () {
    Http::fake(['www.arbeitnow.com/*' => Http::response(arbeitnowPage([[
        'slug' => 'x', 'company_name' => 'X', 'title' => 'T', 'url' => 'https://example.test/x',
    ]], true))]);

    iterator_to_array((new ArbeitnowAdapter)->fetch(), false);

    Http::assertSentCount(ArbeitnowAdapter::MAX_PAGES);
});

it('registers arbeitnow as a source that ships disabled', function () {
    $this->seed(\Database\Seeders\SourceSeeder::class);
    $s = \App\Models\Source::where('key', 'arbeitnow')->first();

    expect($s)->not->toBeNull();
    expect((bool) $s->enabled)->toBeFalse();
});

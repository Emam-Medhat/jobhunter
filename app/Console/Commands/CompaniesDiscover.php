<?php

namespace App\Console\Commands;

use App\Services\Companies\CompanyDiscovery;
use App\Services\Sources\RateLimitedException;
use Illuminate\Console\Command;

/** Manual company discovery from permitted CC0 sources. Never scheduled: runs only when someone invokes it. */
class CompaniesDiscover extends Command
{
    protected $signature = 'companies:discover {--source=wikidata : wikidata or gleif} {--country=EG : country code} {--limit=20}';
    protected $description = 'Discover companies from Wikidata or GLEIF (both CC0), whether or not they are hiring. Manual runs only.';

    public function handle(): int
    {
        $source = (string) $this->option('source');
        abort_unless(in_array($source, ['wikidata', 'gleif'], true), 422);
        $country = (string) $this->option('country');
        $limit = max(1, min(200, (int) $this->option('limit')));
        try {
            $rows = $source === 'wikidata' ? CompanyDiscovery::wikidata($country, $limit) : CompanyDiscovery::gleif($country, $limit);
        } catch (RateLimitedException $e) {
            $this->warn("Rate limited by {$source}; nothing imported. Respect Retry-After before re-running: {$e->getMessage()}");

            return self::FAILURE;
        }
        if (! $rows) { $this->warn('No companies returned.'); return self::SUCCESS; }
        $r = CompanyDiscovery::import($source, $rows);
        $this->info("{$source} / {$country}: {$r['created']} companies imported with provenance, {$r['existing']} already known.");

        return self::SUCCESS;
    }
}

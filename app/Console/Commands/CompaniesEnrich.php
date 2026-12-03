<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\Companies\CompanyEnricher;
use App\Services\Sources\RateLimitedException;
use Illuminate\Console\Command;

/** Manual company enrichment. Never scheduled: it runs only when someone invokes it. */
class CompaniesEnrich extends Command
{
    protected $signature = 'companies:enrich {--source=both : wikidata, gleif or both} {--limit=10} {--id= : one company id} {--force : re-look-up already enriched companies}';
    protected $description = 'Fill empty company profile fields from Wikidata and GLEIF (both CC0). Manual runs only.';

    public function handle(): int
    {
        $source = (string) $this->option('source');
        abort_unless(in_array($source, ['wikidata', 'gleif', 'both'], true), 422);
        $q = Company::query()->withCount(['jobs' => fn ($j) => $j->where('status', 'active')])->orderByDesc('jobs_count');
        if ($id = $this->option('id')) { $q->where('id', (int) $id); } else { $q->limit((int) $this->option('limit')); }
        $done = 0;
        foreach ($q->get() as $c) {
            foreach ($source === 'both' ? ['wikidata', 'gleif'] : [$source] as $s) {
                try {
                    $r = CompanyEnricher::enrich($c, $s, (bool) $this->option('force'));
                    $this->line("#{$c->id} {$c->name} [{$s}]: {$r['status']}".($r['changed'] ? ' ('.implode(', ', $r['changed']).')' : ''));
                } catch (RateLimitedException $e) {
                    $this->warn("Rate limited by {$s}; stopping. Respect Retry-After before re-running: {$e->getMessage()}");

                    return self::FAILURE;
                }
            }
            $done++;
            if (! $id && $done < (int) $this->option('limit')) { sleep(1); } // be polite to keyless public APIs
        }
        $this->info("Done, {$done} companies checked.");

        return self::SUCCESS;
    }
}

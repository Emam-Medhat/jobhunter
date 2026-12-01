<?php

namespace App\Console\Commands;

use App\Models\Job;
use App\Services\Sources\Enricher;
use Illuminate\Console\Command;

class EnrichJobs extends Command
{
    protected $signature = 'jobs:enrich';
    protected $description = 'Fill missing country, city and experience level on stored jobs (inferred, never overwrites existing values)';

    public function handle(): int
    {
        $n = 0;
        Job::withTrashed()->chunkById(200, function ($jobs) use (&$n) {
            foreach ($jobs as $j) {
                $p = Enricher::place($j->location);
                if ($j->country && ($norm = Enricher::normalizeCountry($j->country)) !== $j->country) { $j->forceFill(['country' => $norm])->saveQuietly(); $n++; }
                $new = array_filter([
                    'country' => $j->country ? null : $p['country'],
                    'city' => $j->city ? null : $p['city'],
                    'experience_level' => $j->experience_level ? null : Enricher::experience($j->title),
                ]);
                if ($new) { $j->forceFill($new)->saveQuietly(); $n++; }
            }
        });
        $this->info("Enriched {$n} jobs");

        return 0;
    }
}

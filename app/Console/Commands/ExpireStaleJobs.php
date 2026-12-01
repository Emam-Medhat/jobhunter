<?php

namespace App\Console\Commands;

use App\Services\Sources\StaleJobExpirer;
use Illuminate\Console\Command;

class ExpireStaleJobs extends Command
{
    protected $signature = 'jobs:expire {--days=14}';
    protected $description = 'Mark jobs not seen for N days as expired (only when their sources scanned successfully since)';

    public function handle(StaleJobExpirer $e): int
    {
        $this->info('Expired: '.$e->run((int) $this->option('days')));

        return 0;
    }
}

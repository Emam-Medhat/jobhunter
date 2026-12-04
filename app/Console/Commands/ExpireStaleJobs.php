<?php

namespace App\Console\Commands;

use App\Services\Sources\StaleJobExpirer;
use Illuminate\Console\Command;

class ExpireStaleJobs extends Command
{
    protected $signature = 'jobs:expire {--days=60}';
    protected $description = 'Mark jobs expired when every source says they expired, or when not seen for N days (only when their sources scanned successfully since). Rows are never deleted';

    public function handle(StaleJobExpirer $e): int
    {
        $bySource = $e->bySourceExpiry();
        $this->info('Expired because the source says so: '.$bySource);
        $this->info('Expired because unseen: '.$e->run((int) $this->option('days')));

        return 0;
    }
}

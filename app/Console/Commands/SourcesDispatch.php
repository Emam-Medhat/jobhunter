<?php

namespace App\Console\Commands;

use App\Services\Sources\SourceDispatcher;
use Illuminate\Console\Command;

class SourcesDispatch extends Command
{
    protected $signature = 'sources:dispatch';
    protected $description = 'Run every enabled, due source adapter (locks, intervals and daily caps applied)';

    public function handle(SourceDispatcher $d): int
    {
        $this->info('Ran: '.(implode(', ', $d->dispatch()) ?: 'nothing due'));

        return 0;
    }
}

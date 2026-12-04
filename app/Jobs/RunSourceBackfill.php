<?php

namespace App\Jobs;

use App\Models\Source;
use App\Services\Sources\HimalayasBackfill;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/** One capped backfill run for a source, started by an admin. One at a time per source. */
class RunSourceBackfill implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;
    public int $timeout = 900;
    public int $uniqueFor = 900;

    public function __construct(public int $sourceId, public int $pages = 50) {}

    public function uniqueId(): string { return 'backfill-'.$this->sourceId; }

    public function handle(HimalayasBackfill $b): void
    {
        if ($s = Source::find($this->sourceId)) { $b->run($s, $this->pages); }
    }
}

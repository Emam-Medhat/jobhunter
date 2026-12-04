<?php

namespace App\Console\Concerns;

use Illuminate\Support\Facades\DB;

/**
 * Fixture writers (e2e:seed, e2e:new-job, and anything that copies from the dev database) must never run
 * against real data. The guard throws instead of returning quietly, so a wrong environment fails loudly.
 */
trait TestDatabaseOnly
{
    protected function assertTestDatabaseOnly(): void
    {
        if (app()->environment('production')) {
            throw new \RuntimeException($this->getName().' is a fixture command and is refused when APP_ENV is production.');
        }
        if (app()->environment() !== 'testing' || DB::connection()->getDatabaseName() !== 'jobhunter_test') {
            throw new \RuntimeException($this->getName().' only runs with APP_ENV=testing on the jobhunter_test database.');
        }
    }

    /** Fixture commands do not show up in `artisan list` outside the testing environment. */
    public function isHidden(): bool
    {
        return ! app()->environment('testing');
    }
}

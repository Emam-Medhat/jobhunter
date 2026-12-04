<?php

namespace App\Console\Commands;

use App\Models\Source;
use App\Services\Sources\JobIngestor;
use App\Console\Concerns\TestDatabaseOnly;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Browser-test support: ingest one fresh fixture job (created now). Test database only, same guard as e2e:seed. */
class E2eNewJob extends Command
{
    use TestDatabaseOnly;

    protected $signature = 'e2e:new-job {title=Fresh Alert Fixture Engineer} {location=Cairo, Egypt} {company=Alert Brightwell Software}';
    protected $description = 'Ingest one fresh fixture job through the real ingestor (testing only)';

    public function handle(): int
    {
        $this->assertTestDatabaseOnly();
        $gh = Source::where('key', 'greenhouse')->firstOrFail();
        $id = 'fxalert'.now()->format('Hisu');
        app(JobIngestor::class)->ingest($gh, [
            'external_id' => $id, 'title' => $this->argument('title'), 'company_name' => $this->argument('company'),
            'location' => $this->argument('location'), 'workplace_type' => 'onsite', 'employment_type' => 'full_time',
            'description' => '<p>Fresh fixture for saved-search alerts.</p>',
            'application_url' => 'https://boards.example.test/'.$id, 'original_url' => 'https://boards.example.test/'.$id,
            'published_at' => now(),
        ]);
        $this->info('ingested '.$id);

        return self::SUCCESS;
    }
}

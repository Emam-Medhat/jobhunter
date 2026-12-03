<?php

namespace App\Console\Commands;

use App\Services\Companies\CompaniesHouse;
use App\Services\Companies\CompanyImporter;
use Illuminate\Console\Command;

/** Import one UK company from Companies House by company number. Needs a free API key in /admin/credentials; on-demand only. */
class CompaniesImportCh extends Command
{
    protected $signature = 'companies:import-ch {number : Companies House company number}';

    protected $description = 'Import one company from Companies House (free key) into the directory';

    public function handle(): int
    {
        if (! CompaniesHouse::configured()) {
            $this->warn('Companies House key not configured. Add it under /admin/credentials (source companies_house).');

            return self::FAILURE;
        }
        $m = CompaniesHouse::profile($this->argument('number'));
        if (! $m) { $this->warn('No Companies House record for '.$this->argument('number')); return self::FAILURE; }

        $r = CompanyImporter::import([
            'legal_name' => $m['legal_name'], 'entity_status' => $m['status'],
            'country' => $m['country'], 'city' => $m['city'], 'industry' => $m['industry'],
        ], 'companies_house', 'ch_number', $m['number']);

        $this->info($r['status'].' company #'.$r['company_id'].' ('.$m['legal_name'].')');

        return self::SUCCESS;
    }
}

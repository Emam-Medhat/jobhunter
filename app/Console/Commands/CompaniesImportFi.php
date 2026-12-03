<?php

namespace App\Console\Commands;

use App\Services\Companies\FinlandPrh;
use App\Services\Companies\CompanyImporter;
use Illuminate\Console\Command;

/** Import one company from Finland (PRH/YTJ, keyless). On-demand only, never scheduled. */
class CompaniesImportFi extends Command
{
    protected $signature = 'companies:import-fi {id : Business ID (XXXXXXX-X)}';

    protected $description = 'Import one company from Finland (PRH/YTJ, keyless) into the directory';

    public function handle(): int
    {
        $id = trim($this->argument('id'));
        $m = FinlandPrh::byBusinessId($id);
        if (! $m) { $this->warn('No record for '.$id); return self::FAILURE; }

        $r = CompanyImporter::import([
            'legal_name' => $m['legal_name'], 'entity_status' => $m['status'],
            'country' => $m['country'], 'city' => $m['city'], 'industry' => $m['industry'],
        ], 'fi_prh', 'fi_ytunnus', $m['business_id']);

        $this->info($r['status'].' company #'.$r['company_id'].' ('.$m['legal_name'].')');

        return self::SUCCESS;
    }
}

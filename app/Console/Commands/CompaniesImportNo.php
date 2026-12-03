<?php

namespace App\Console\Commands;

use App\Services\Companies\NorwayBrreg;
use App\Services\Companies\CompanyImporter;
use Illuminate\Console\Command;

/** Import one company from Norway (Bronnoysund, keyless). On-demand only, never scheduled. */
class CompaniesImportNo extends Command
{
    protected $signature = 'companies:import-no {id : organisasjonsnummer}';

    protected $description = 'Import one company from Norway (Bronnoysund, keyless) into the directory';

    public function handle(): int
    {
        $id = trim($this->argument('id'));
        $m = NorwayBrreg::byOrgnr($id);
        if (! $m) { $this->warn('No record for '.$id); return self::FAILURE; }

        $r = CompanyImporter::import([
            'legal_name' => $m['legal_name'], 'entity_status' => $m['status'],
            'country' => $m['country'], 'city' => $m['city'], 'industry' => $m['industry'],
        ], 'no_brreg', 'no_orgnr', $m['orgnr']);

        $this->info($r['status'].' company #'.$r['company_id'].' ('.$m['legal_name'].')');

        return self::SUCCESS;
    }
}

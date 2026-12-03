<?php

namespace App\Console\Commands;

use App\Services\Companies\CompanyImporter;
use App\Services\Companies\SecEdgar;
use Illuminate\Console\Command;

/** Import one US public company from SEC EDGAR by CIK or ticker. Free official source; on-demand only, never scheduled. */
class CompaniesImportEdgar extends Command
{
    protected $signature = 'companies:import-edgar {id : CIK number or stock ticker}';

    protected $description = 'Import one company from SEC EDGAR (free, US public companies) into the directory';

    public function handle(): int
    {
        $id = trim($this->argument('id'));
        $m = ctype_digit($id) ? SecEdgar::byCik($id) : SecEdgar::byTicker($id);
        if (! $m) { $this->warn('No EDGAR record for '.$id); return self::FAILURE; }

        $r = CompanyImporter::import([
            'legal_name' => $m['legal_name'], 'entity_status' => null,
            'country' => $m['country'], 'city' => $m['city'], 'industry' => $m['industry'],
        ], 'sec_edgar', 'sec_cik', $m['cik']);

        $this->info($r['status'].' company #'.$r['company_id'].' ('.$m['legal_name'].')');

        return self::SUCCESS;
    }
}

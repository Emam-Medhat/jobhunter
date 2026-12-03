<?php

namespace App\Console\Commands;

use App\Services\Companies\FranceAnnuaire;
use App\Services\Companies\CompanyImporter;
use Illuminate\Console\Command;

/** Import one company from France (annuaire-entreprises, keyless). On-demand only, never scheduled. */
class CompaniesImportFr extends Command
{
    protected $signature = 'companies:import-fr {id : SIREN number}';

    protected $description = 'Import one company from France (annuaire-entreprises, keyless) into the directory';

    public function handle(): int
    {
        $id = trim($this->argument('id'));
        $m = FranceAnnuaire::bySiren($id);
        if (! $m) { $this->warn('No record for '.$id); return self::FAILURE; }

        $r = CompanyImporter::import([
            'legal_name' => $m['legal_name'], 'entity_status' => $m['status'],
            'country' => $m['country'], 'city' => $m['city'], 'industry' => $m['industry'],
        ], 'fr_annuaire', 'fr_siren', $m['siren']);

        $this->info($r['status'].' company #'.$r['company_id'].' ('.$m['legal_name'].')');

        return self::SUCCESS;
    }
}

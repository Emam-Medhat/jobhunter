<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CompanyCareerPage;
use App\Models\Source;
use Illuminate\Console\Command;

class BoardsImport extends Command
{
    protected $signature = 'boards:import-approved {--file=docs/COMPANY_LIST.md} {--approve-rows=1-24}';
    protected $description = 'Store the user-approved company list. Only rows in --approve-rows get approved=1. Nothing is enabled or fetched.';

    private const NAMES = ['scaleai' => 'Scale AI', 'strategicgears' => 'Strategic Gears', 'global-cxm' => 'Global CXM', 'xm' => 'XM', 'ruyaai' => 'Ruya AI',
        'insiderone' => 'Insider One', 'mongodb' => 'MongoDB', 'gitlab' => 'GitLab'];

    public function handle(): int
    {
        [$from, $to] = array_map('intval', explode('-', $this->option('approve-rows')));
        $n = 0;
        foreach (file(base_path($this->option('file')), FILE_IGNORE_NEW_LINES) as $line) {
            if (! preg_match('/^\|\s*(\d+)\s*\|\s*([\w\-]+)\s*\|\s*(greenhouse|lever|lever-eu)\s*\|/i', $line, $m)) { continue; }
            [, $row, $slug, $platform] = $m;
            $source = Source::where('key', $platform === 'greenhouse' ? 'greenhouse' : 'lever')->firstOrFail();
            $company = Company::firstOrCreate(['normalized_name' => strtolower($slug)], ['name' => self::NAMES[$slug] ?? ucfirst($slug)]);
            CompanyCareerPage::updateOrCreate(['source_id' => $source->id, 'board_slug' => $slug], [
                'company_id' => $company->id, 'api_host' => strtolower($platform) === 'lever-eu' ? 'api.eu.lever.co' : null,
                'approved' => (int) $row >= $from && (int) $row <= $to,
            ]);
            $n++;
        }
        $this->info("Imported {$n} boards; approved=".CompanyCareerPage::where('approved', true)->count().', enabled='.CompanyCareerPage::where('enabled', true)->count());

        return 0;
    }
}

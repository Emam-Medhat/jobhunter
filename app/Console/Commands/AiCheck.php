<?php

namespace App\Console\Commands;

use App\Services\Ai\AiException;
use App\Services\Ai\AiManager;
use Illuminate\Console\Command;

/**
 * Manual, real connectivity check for the configured AI provider. Run it once after a key is saved on /admin/credentials.
 * It sends one tiny fixed prompt with NO CV data and prints status only (never the key). It is never run by the test suite.
 */
class AiCheck extends Command
{
    protected $signature = 'ai:check';
    protected $description = 'Send one tiny fixed request to the configured AI provider to verify real connectivity';

    public function handle(): int
    {
        if (! AiManager::configured()) {
            $this->error('No AI provider is configured. Enter a key on /admin/credentials and choose the provider on /admin/settings.');

            return self::FAILURE;
        }
        $p = AiManager::selected();
        $this->line("Provider: $p, model: ".AiManager::model($p));
        try {
            $r = AiManager::provider()->completeJson('Reply with a JSON object only.', 'Return {"ok": true}.');
        } catch (AiException $e) {
            $this->error('FAILED ('.$e->getCode().'): '.$e->getMessage());

            return self::FAILURE;
        }
        $ok = ($r['json']['ok'] ?? null) === true;
        $this->line(($ok ? 'OK' : 'UNEXPECTED ANSWER').' tokens_in='.($r['tokens_in'] ?? '?').' tokens_out='.($r['tokens_out'] ?? '?'));

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}

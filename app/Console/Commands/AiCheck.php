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
    protected $signature = 'ai:check {--provider= : openai, anthropic or gemini (default: the selected provider)}';
    protected $description = 'Send one tiny fixed request to the configured AI provider to verify real connectivity';

    public function handle(): int
    {
        $p = $this->option('provider') ?: AiManager::selected();
        if (! $p || ! isset(AiManager::PROVIDERS[$p])) {
            $this->error('No provider selected. Enter a key on /admin/credentials, choose the provider on /admin/settings, or pass --provider=.');

            return self::FAILURE;
        }
        $this->line("Provider: $p, model: ".AiManager::model($p));
        try {
            $r = AiManager::check($p);
        } catch (AiException $e) {
            $this->error('FAILED ('.$e->kind.'): '.$e->getMessage());

            return self::FAILURE;
        }
        $ok = ($r['json']['ok'] ?? null) === true;
        $this->line(($ok ? 'OK' : 'UNEXPECTED ANSWER').' tokens_in='.($r['tokens_in'] ?? '?').' tokens_out='.($r['tokens_out'] ?? '?'));

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}

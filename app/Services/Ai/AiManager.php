<?php

namespace App\Services\Ai;

use Illuminate\Support\Facades\DB;
use App\Services\Settings;
use App\Services\Sources\SourceCredentials;

/** Chooses the provider from system settings. Keys come from encrypted server storage only. */
class AiManager
{
    public const PROVIDERS = ['openai' => 'ai_openai', 'anthropic' => 'ai_anthropic', 'gemini' => 'ai_gemini'];
    public const DEFAULT_MODELS = ['openai' => 'gpt-4o-mini', 'anthropic' => 'claude-3-5-haiku-latest', 'gemini' => 'gemini-1.5-flash'];

    /** Test hook: a closure returning an AiProvider replaces the real one. Never set outside tests. */
    public static ?\Closure $override = null;

    public static function selected(): ?string
    {
        $p = Settings::get('ai.provider');

        return isset(self::PROVIDERS[$p]) ? $p : null;
    }

    public static function model(string $provider): string
    {
        return (string) (Settings::get("ai.model.$provider") ?: self::DEFAULT_MODELS[$provider]);
    }

    public static function configured(): bool
    {
        if (self::$override) { return true; }
        return self::chain() !== [];
    }

    public static function provider(): AiProvider
    {
        if (self::$override) { return (self::$override)(); }
        $p = self::selected();
        if (! $p || ! SourceCredentials::has(self::PROVIDERS[$p], 'key')) { throw new AiException('not_configured', 'No AI provider is configured.'); }
        $m = self::model($p);

        return match ($p) { 'openai' => new OpenAiProvider($m), 'anthropic' => new AnthropicProvider($m), 'gemini' => new GeminiProvider($m) };
    }

    /** Providers to try, in order: the selected one first, then the fallback list. Only those with a saved key. */
    public static function chain(): array
    {
        $order = array_merge([self::selected()], (array) Settings::get('ai.fallback', []));
        $out = [];
        foreach ($order as $p) {
            if ($p && isset(self::PROVIDERS[$p]) && ! in_array($p, $out, true) && SourceCredentials::has(self::PROVIDERS[$p], 'key')) { $out[] = $p; }
        }

        return $out;
    }

    /** Admin-entered price in USD per million tokens, or null. No prices are bundled: they change and were not verified. */
    public static function price(string $provider): ?array
    {
        $p = Settings::get("ai.price.$provider");

        return is_array($p) && isset($p['in'], $p['out']) ? ['in' => (float) $p['in'], 'out' => (float) $p['out']] : null;
    }

    public static function estimateCost(string $provider, ?int $in, ?int $out): ?float
    {
        $pr = self::price($provider);

        return ($pr && $in !== null && $out !== null) ? round(($in * $pr['in'] + $out * $pr['out']) / 1_000_000, 6) : null;
    }

    /**
     * Runs one JSON completion through the provider chain, writes one usage row per attempt (no prompts, no content), and falls back
     * to the next provider on any failure. If every provider fails it throws the most useful error (a retryable one when there was one).
     * @return array{json:array,tokens_in:?int,tokens_out:?int,provider:string,model:?string,fallback:bool}
     */
    public static function complete(string $feature, ?int $userId, string $system, string $user): array
    {
        if ($userId) { \App\Support\Throttle::hit('ai', $userId, 20, 60); }
        if (self::$override) {
            $p = (self::$override)();
            $r = $p->completeJson($system, $user);

            return $r + ['provider' => $p->name(), 'model' => null, 'fallback' => false];
        }
        $chain = self::chain();
        if (! $chain) { throw new AiException('not_configured', 'No AI provider is configured.'); }
        $errors = [];
        foreach ($chain as $i => $name) {
            $model = self::model($name);
            $t0 = microtime(true);
            try {
                $r = self::make($name, $model)->completeJson($system, $user);
                self::log($userId, $feature, $name, $model, 'ok', null, $i + 1, $i > 0, $r['tokens_in'] ?? null, $r['tokens_out'] ?? null, $t0);

                return $r + ['provider' => $name, 'model' => $model, 'fallback' => $i > 0];
            } catch (AiException $e) {
                self::log($userId, $feature, $name, $model, 'failed', $e->kind, $i + 1, $i > 0, null, null, $t0);
                $errors[] = $e;
            }
        }
        foreach ($errors as $e) { if ($e->retryable()) { throw $e; } }

        throw end($errors);
    }

    /** One real request to one named provider, logged as feature "check". Used by ai:check and the admin test button. */
    public static function check(string $provider, ?int $userId = null): array
    {
        if (! isset(self::PROVIDERS[$provider]) || ! SourceCredentials::has(self::PROVIDERS[$provider], 'key')) { throw new AiException('not_configured', "No key saved for $provider."); }
        $model = self::model($provider); $t0 = microtime(true);
        try {
            $r = self::make($provider, $model)->completeJson('Reply with a JSON object only.', 'Return {"ok": true}.');
        } catch (AiException $e) {
            self::log($userId, 'check', $provider, $model, 'failed', $e->kind, 1, false, null, null, $t0);
            throw $e;
        }
        self::log($userId, 'check', $provider, $model, 'ok', null, 1, false, $r['tokens_in'] ?? null, $r['tokens_out'] ?? null, $t0);

        return $r;
    }

    private static function make(string $name, string $model): AiProvider
    {
        return match ($name) { 'openai' => new OpenAiProvider($model), 'anthropic' => new AnthropicProvider($model), 'gemini' => new GeminiProvider($model) };
    }

    private static function log(?int $userId, string $feature, string $provider, string $model, string $outcome, ?string $kind, int $attempt, bool $fallback, ?int $in, ?int $out, float $t0): void
    {
        DB::table('ai_usage_logs')->insert(['user_id' => $userId, 'feature' => $feature, 'provider' => $provider, 'model' => $model, 'outcome' => $outcome, 'error_kind' => $kind, 'attempt' => $attempt,
            'fallback' => $fallback, 'tokens_in' => $in, 'tokens_out' => $out, 'latency_ms' => (int) round((microtime(true) - $t0) * 1000), 'est_cost_usd' => self::estimateCost($provider, $in, $out), 'created_at' => now()]);
    }
}

<?php

namespace App\Services\Ai;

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
        $p = self::selected();

        return $p !== null && SourceCredentials::has(self::PROVIDERS[$p], 'key');
    }

    public static function provider(): AiProvider
    {
        if (self::$override) { return (self::$override)(); }
        $p = self::selected();
        if (! $p || ! SourceCredentials::has(self::PROVIDERS[$p], 'key')) { throw new AiException('not_configured', 'No AI provider is configured.'); }
        $m = self::model($p);

        return match ($p) { 'openai' => new OpenAiProvider($m), 'anthropic' => new AnthropicProvider($m), 'gemini' => new GeminiProvider($m) };
    }
}

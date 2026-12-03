<?php

namespace App\Services\Sources;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/** Provider credentials: encrypted in the database (set by an admin) with the server environment as fallback. Never logged or displayed. */
class SourceCredentials
{
    public const FIELDS = [
        'usajobs' => ['key' => 'API key', 'email' => 'Registered email (User-Agent)'],
        'jooble' => ['key' => 'API key'],
        'ai_openai' => ['key' => 'OpenAI API key'],
        'ai_anthropic' => ['key' => 'Anthropic API key'],
        'ai_gemini' => ['key' => 'Gemini API key'],
        'companies_house' => ['key' => 'API key'],
    ];
    private const ENV = ['usajobs.key' => 'services.usajobs.key', 'usajobs.email' => 'services.usajobs.email', 'jooble.key' => 'services.jooble.key', 'ai_openai.key' => 'services.openai.key', 'ai_anthropic.key' => 'services.anthropic.key', 'ai_gemini.key' => 'services.gemini.key', 'companies_house.key' => 'services.companies_house.key'];

    public static function get(string $source, string $name): ?string
    {
        $row = DB::table('source_credentials')->where('source_key', $source)->where('name', $name)->first();
        if ($row) {
            try { return Crypt::decryptString($row->value); } catch (\Throwable) { return null; }
        }

        return config(self::ENV["$source.$name"] ?? '') ?: null;
    }

    public static function has(string $source, string $name): bool
    {
        return filled(self::get($source, $name));
    }

    public static function complete(string $source): bool
    {
        foreach (array_keys(self::FIELDS[$source] ?? []) as $n) {
            if (! self::has($source, $n)) { return false; }
        }

        return isset(self::FIELDS[$source]);
    }

    public static function set(string $source, string $name, string $value, ?int $userId): void
    {
        abort_unless(isset(self::FIELDS[$source][$name]), 422);
        DB::table('source_credentials')->updateOrInsert(['source_key' => $source, 'name' => $name], ['value' => Crypt::encryptString($value), 'updated_by' => $userId, 'updated_at' => now(), 'created_at' => now()]);
    }

    public static function forget(string $source): void
    {
        DB::table('source_credentials')->where('source_key', $source)->delete();
    }

    public static function updatedAt(string $source): ?string
    {
        return DB::table('source_credentials')->where('source_key', $source)->max('updated_at');
    }
}

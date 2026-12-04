<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Single-use two-factor recovery codes. A code is 10 characters from a 31-letter alphabet (about 49 bits), written "abcde-fghjk".
 * Only HMAC-SHA256(code, APP_KEY) is stored. The plain codes are returned once by generate() and cannot be read again.
 */
class RecoveryCodes
{
    public const COUNT = 10;
    private const ALPHABET = 'abcdefghjkmnpqrstuvwxyz23456789';   // no i, l, o, 0, 1

    public static function hash(string $code): string
    {
        return hash_hmac('sha256', self::normalize($code), (string) config('app.key'));
    }

    public static function normalize(string $code): string { return preg_replace('/[^a-z0-9]/', '', mb_strtolower($code)) ?? ''; }

    /** Replaces the user's whole set. Returns the plain codes, once. */
    public static function generate(User $user): array
    {
        $codes = [];
        while (count($codes) < self::COUNT) {
            $s = '';
            for ($i = 0; $i < 10; $i++) { $s .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)]; }
            $codes[$s] = substr($s, 0, 5).'-'.substr($s, 5);
        }
        DB::transaction(function () use ($user, $codes) {
            DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->delete();
            DB::table('two_factor_recovery_codes')->insert(array_map(fn ($c) => ['user_id' => $user->id, 'code_hash' => self::hash($c), 'created_at' => now(), 'updated_at' => now()], array_values($codes)));
        });

        return array_values($codes);
    }

    /** True once, for an unused code of this user. The update is the single-use guard, so two racing requests cannot both pass. */
    public static function consume(User $user, string $code): bool
    {
        if (strlen(self::normalize($code)) !== 10) { return false; }

        return DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->where('code_hash', self::hash($code))->whereNull('used_at')->update(['used_at' => now(), 'updated_at' => now()]) === 1;
    }

    public static function remaining(User $user): int
    {
        return DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->whereNull('used_at')->count();
    }

    public static function clear(User $user): void { DB::table('two_factor_recovery_codes')->where('user_id', $user->id)->delete(); }
}

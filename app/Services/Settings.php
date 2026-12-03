<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/** System settings stored in MySQL (admin-editable). Never holds secrets: keys live in source_credentials, encrypted. */
class Settings
{
    public static function get(string $key, mixed $default = null): mixed
    {
        $row = DB::table('app_settings')->where('key', $key)->value('value');

        return $row === null ? $default : json_decode($row, true);
    }

    public static function set(string $key, mixed $value, ?int $userId = null): void
    {
        DB::table('app_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value), 'updated_by' => $userId, 'updated_at' => now(), 'created_at' => now()]);
    }
}

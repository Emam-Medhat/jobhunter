<?php

namespace App\Services\Ai\Features;

/** Cleans model output before it is stored or shown. Output is plain text only: tags are removed, length is capped. */
class Clean
{
    public static function text(mixed $v, int $max): ?string
    {
        if (! is_string($v)) { return null; }
        $v = trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', strip_tags($v)));

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    public static function list(mixed $v, int $items, int $max): array
    {
        $out = [];
        foreach (is_array($v) ? $v : [] as $x) { $t = self::text($x, $max); if ($t !== null) { $out[] = $t; } if (count($out) >= $items) { break; } }

        return $out;
    }

    public static function enum(mixed $v, array $allowed, string $default): string { return is_string($v) && in_array(strtolower($v), $allowed, true) ? strtolower($v) : $default; }
}

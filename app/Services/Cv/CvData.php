<?php

namespace App\Services\Cv;

/** The one shape CV data may have, for parser output and for manual corrections. Everything is trimmed, typed and length-limited. */
class CvData
{
    public const FIELDS = ['full_name', 'email', 'phone', 'location', 'summary', 'skills', 'experience', 'education', 'certifications', 'languages', 'projects'];

    public static function empty(): array
    {
        return ['full_name' => '', 'email' => '', 'phone' => '', 'location' => '', 'summary' => '', 'skills' => [], 'experience' => [], 'education' => [], 'certifications' => [], 'languages' => [], 'projects' => []];
    }

    private static function s(mixed $v, int $max): string
    {
        return is_scalar($v) ? mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', (string) $v)), 0, $max) : '';
    }

    private static function list(mixed $v, int $items, int $max): array
    {
        $out = [];
        foreach ((array) $v as $x) {
            $x = self::s($x, $max);
            if ($x !== '' && ! in_array(mb_strtolower($x), array_map('mb_strtolower', $out), true)) { $out[] = $x; }
            if (count($out) >= $items) { break; }
        }

        return $out;
    }

    public static function normalize(array $in): array
    {
        $d = self::empty();
        foreach (['full_name' => 150, 'email' => 190, 'phone' => 40, 'location' => 150, 'summary' => 3000] as $k => $max) { $d[$k] = self::s($in[$k] ?? '', $max); }
        if ($d['email'] !== '' && ! filter_var($d['email'], FILTER_VALIDATE_EMAIL)) { $d['email'] = ''; }
        $d['skills'] = self::list($in['skills'] ?? [], 100, 80);
        $d['certifications'] = self::list($in['certifications'] ?? [], 30, 200);
        foreach (array_slice((array) ($in['experience'] ?? []), 0, 30) as $e) {
            $e = (array) $e;
            $row = ['title' => self::s($e['title'] ?? '', 150), 'company' => self::s($e['company'] ?? '', 150), 'start' => self::s($e['start'] ?? '', 30), 'end' => self::s($e['end'] ?? '', 30), 'description' => self::s($e['description'] ?? '', 3000)];
            if ($row['title'] !== '' || $row['company'] !== '') { $d['experience'][] = $row; }
        }
        foreach (array_slice((array) ($in['education'] ?? []), 0, 20) as $e) {
            $e = (array) $e;
            $row = ['degree' => self::s($e['degree'] ?? '', 150), 'institution' => self::s($e['institution'] ?? '', 150), 'year' => self::s($e['year'] ?? '', 30)];
            if ($row['degree'] !== '' || $row['institution'] !== '') { $d['education'][] = $row; }
        }
        foreach (array_slice((array) ($in['languages'] ?? []), 0, 20) as $e) {
            $e = (array) $e;
            $row = ['language' => self::s($e['language'] ?? '', 60), 'level' => self::s($e['level'] ?? '', 40)];
            if ($row['language'] !== '') { $d['languages'][] = $row; }
        }
        foreach (array_slice((array) ($in['projects'] ?? []), 0, 20) as $e) {
            $e = (array) $e;
            $row = ['name' => self::s($e['name'] ?? '', 150), 'description' => self::s($e['description'] ?? '', 1500)];
            if ($row['name'] !== '') { $d['projects'][] = $row; }
        }

        return $d;
    }
}

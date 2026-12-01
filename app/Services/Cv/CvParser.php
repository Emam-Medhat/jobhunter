<?php

namespace App\Services\Cv;

use App\Services\Sources\Enricher;

/**
 * Rule-based CV parser. Everything it returns is an inference from the text, to be reviewed by the user.
 * It never invents a value: a field it cannot find stays empty.
 */
class CvParser
{
    public const VERSION = 'rules-1';

    private const HEADINGS = [
        'summary' => 'professional summary|summary|profile|objective|about me|about',
        'skills' => 'technical skills|key skills|core competencies|skills|competencies',
        'experience' => 'work experience|professional experience|employment history|employment|experience|work history',
        'education' => 'education|academic background|qualifications',
        'certifications' => 'certifications|certificates|licenses|courses',
        'languages' => 'languages',
        'projects' => 'projects|personal projects|selected projects',
    ];
    private const MONTH = '(?:jan|feb|mar|apr|may|jun|jul|aug|sep|sept|oct|nov|dec)[a-z]*\.?';
    private const DATE = '(?:'.self::MONTH.'\s+\d{4}|\d{1,2}\/\d{4}|\d{4})';

    public static function parse(string $text): array
    {
        $lines = array_map(fn ($l) => trim($l), explode("\n", $text));
        $sections = ['header' => []]; $cur = 'header';
        foreach ($lines as $l) {
            if ($l === '') { continue; }
            $h = self::heading($l);
            if ($h) { $cur = $h; $sections[$cur] ??= []; continue; }
            $sections[$cur][] = $l;
        }
        $d = CvData::empty();
        $header = $sections['header'];
        $joined = implode("\n", $header);
        if (preg_match('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $text, $m)) { $d['email'] = $m[0]; }
        if (preg_match('/(?<![\d])(\+?\d[\d\s\-().]{7,18}\d)(?![\d])/', $joined, $m) && ! preg_match('/^\d{4}\s*[-–]\s*\d{4}$/', trim($m[1]))) { $d['phone'] = trim($m[1]); }
        foreach ($header as $l) {
            if ($d['full_name'] === '' && ! str_contains($l, '@') && ! preg_match('/\d/', $l) && preg_match('/^\p{L}[\p{L}.\'\- ]{3,60}$/u', $l) && str_word_count($l) >= 2 && str_word_count($l) <= 5) { $d['full_name'] = $l; continue; }
            if ($d['location'] === '' && ! str_contains($l, '@') && strlen($l) <= 80) {
                foreach (preg_split('/\s*[|•·]\s*/u', $l) as $part) {
                    if (! preg_match('/\d/', $part) && Enricher::place($part)['country']) { $d['location'] = $part; break 2; }
                }
            }
        }
        $d['summary'] = implode(' ', $sections['summary'] ?? []);
        $d['skills'] = self::tokens($sections['skills'] ?? []);
        $d['certifications'] = array_map(fn ($l) => ltrim($l, "-•*· \t"), $sections['certifications'] ?? []);
        $d['languages'] = array_map(function ($t) {
            return preg_match('/^(.+?)\s*[(:\-–]\s*([^)]+)\)?$/u', $t, $m) ? ['language' => trim($m[1]), 'level' => trim($m[2])] : ['language' => $t, 'level' => ''];
        }, self::tokens($sections['languages'] ?? []));
        $d['experience'] = self::experience($sections['experience'] ?? []);
        $d['education'] = self::education($sections['education'] ?? []);
        $d['projects'] = self::projects($sections['projects'] ?? []);

        return CvData::normalize($d);
    }

    private static function heading(string $l): ?string
    {
        $c = rtrim(trim($l), ':');
        if (mb_strlen($c) > 40) { return null; }
        foreach (self::HEADINGS as $k => $re) {
            if (preg_match('/^(?:'.$re.')$/i', $c)) { return $k; }
        }

        return null;
    }

    private static function tokens(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            if (str_contains($l, ':') && ! str_contains($l, '(')) { $l = substr($l, strpos($l, ':') + 1); }
            foreach (preg_split('/\s*[,;•·|]\s*|\s+-\s+|^\s*[-*]\s*/u', $l) as $t) {
                $t = trim($t, " \t-•*");
                if ($t !== '' && mb_strlen($t) <= 60) { $out[] = $t; }
            }
        }

        return $out;
    }

    private static function experience(array $lines): array
    {
        $range = '/('.self::DATE.')\s*(?:-|–|—|to)\s*(present|current|now|'.self::DATE.')/iu';
        $entries = []; $pending = []; $cur = null;
        foreach ($lines as $l) {
            if (preg_match($range, $l, $m)) {
                if ($cur) { $entries[] = $cur; }
                $rest = trim(preg_replace($range, '', $l), " \t-–—|,()");
                $head = $rest !== '' ? [$rest] : array_slice($pending, -1);
                $cur = ['head' => $head[0] ?? '', 'start' => $m[1], 'end' => $m[2], 'desc' => []];
                $pending = [];
            } elseif (preg_match('/^[-•*·]\s*/u', $l)) {
                if ($cur) { $cur['desc'][] = preg_replace('/^[-•*·]\s*/u', '', $l); }
            } else {
                // A non-bullet line is the heading of the next entry, unless it clearly continues a description.
                if ($cur && ! empty($cur['desc'])) { $entries[] = $cur; $cur = null; }
                $pending[] = $l;
            }
        }
        if ($cur) { $entries[] = $cur; }
        $out = [];
        foreach ($entries as $e) {
            $parts = preg_split('/\s+(?:at|@)\s+|\s+[-–—|]\s+|,\s+/iu', $e['head'], 2);
            $out[] = ['title' => trim($parts[0] ?? ''), 'company' => trim($parts[1] ?? ''), 'start' => $e['start'], 'end' => $e['end'], 'description' => implode("\n", $e['desc'])];
        }

        return $out;
    }

    private static function education(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $year = preg_match('/(?:19|20)\d{2}(?:\s*[-–]\s*(?:(?:19|20)\d{2}|present))?/i', $l, $m) ? $m[0] : '';
            $rest = trim(str_replace($year, '', $l), " \t,|-–");
            $parts = array_map('trim', preg_split('/\s*[,|]\s*|\s+[-–]\s+/u', $rest));
            $out[] = ['degree' => $parts[0] ?? '', 'institution' => $parts[1] ?? '', 'year' => $year];
        }

        return $out;
    }

    private static function projects(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $parts = preg_split('/\s+[-–:]\s+/u', ltrim($l, "-•*· "), 2);
            $out[] = ['name' => $parts[0], 'description' => $parts[1] ?? ''];
        }

        return $out;
    }
}

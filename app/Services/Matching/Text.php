<?php

namespace App\Services\Matching;

/** Cheap text helpers shared by the matcher: skill spotting, seniority and required years from job text. */
class Text
{
    private static ?array $alias = null;

    /** alias (lowercase) => [canonical, type] */
    private static function aliases(): array
    {
        if (self::$alias === null) {
            self::$alias = [];
            foreach (['technical', 'soft'] as $type) {
                foreach (config("skills.$type") as $canon => $list) {
                    self::$alias[$canon] = [$canon, $type];
                    foreach ($list as $a) { self::$alias[$a] = [$canon, $type]; }
                }
            }
            // German/French labels documented by ESCO (config/skills.php 'intl'); they inherit the type of their canonical skill. Apostrophes split tokens, so they split here too.
            foreach (config('skills.intl', []) as $canon => $list) {
                $type = self::$alias[$canon][1] ?? null;
                foreach ($list as $a) { if ($type) { self::$alias[mb_strtolower(str_replace(["'", '’'], ' ', $a))] = [$canon, $type]; } }
            }
        }

        return self::$alias;
    }

    public static function clean(string $html): string
    {
        return mb_strtolower(html_entity_decode(strip_tags(preg_replace('/<(br|p|li|div)[^>]*>/i', ' ', $html)), ENT_QUOTES | ENT_HTML5));
    }

    /** @return array<string,string> canonical => type, found as whole words or 2-3 word phrases */
    public static function skills(string $text): array
    {
        $alias = self::aliases();
        preg_match_all('/[\p{Latin}\p{N}][\p{Latin}\p{N}+#.\-]*/u', preg_replace('/[\p{Z}\p{C}]+/u', ' ', str_replace(['ci/cd', "'", '’'], ['cicd', ' ', ' '], mb_substr(self::clean($text), 0, 8000))), $m);
        $w = array_map(fn ($x) => rtrim($x, '.-'), $m[0]);
        $found = [];
        for ($i = 0, $n = count($w); $i < $n; $i++) {
            foreach ([1, 2, 3, 4, 5] as $len) {
                if ($i + $len > $n) { break; }
                $g = implode(' ', array_slice($w, $i, $len));
                if (isset($alias[$g]) && ! in_array($g, ['c', 'r'], true)) { [$c, $t] = $alias[$g]; $found[$c] = $t; }
            }
        }

        return $found;
    }

    /** 0 intern, 1 junior, 2 mid, 3 senior, 4 lead, 5 director+; null when the title says nothing. */
    public static function seniority(string $title): ?int
    {
        $t = ' '.mb_strtolower($title).' ';
        return match (true) {
            (bool) preg_match('/\b(intern|internship|trainee|apprentice)\b/', $t) => 0,
            (bool) preg_match('/\b(director|head of|vp|vice president|chief|cto|ceo)\b/', $t) => 5,
            (bool) preg_match('/\b(principal|staff|lead|manager)\b/', $t) && ! preg_match('/\b(senior|sr)\b/', $t) => 4,
            (bool) preg_match('/\b(senior|sr)\b/', $t) => 3,
            (bool) preg_match('/\b(junior|jr|entry[- ]level|graduate)\b/', $t) => 1,
            (bool) preg_match('/\b(mid|middle|intermediate)\b/', $t) => 2,
            default => null,
        };
    }

    public static function requiredYears(string $text): ?int
    {
        $t = mb_substr(self::clean($text), 0, 8000);
        if (preg_match_all('/(\d{1,2})\s*\+?\s*(?:-\s*\d{1,2}\s*)?(?:years|yrs)[^.]{0,40}experience|experience[^.]{0,40}?(\d{1,2})\s*\+?\s*(?:years|yrs)/', $t, $m, PREG_SET_ORDER)) {
            $vals = array_map(fn ($x) => (int) ($x[1] !== '' ? $x[1] : ($x[2] ?? 0)), $m);
            $vals = array_filter($vals, fn ($v) => $v > 0 && $v <= 30);

            return $vals ? min($vals) : null;
        }

        return null;
    }

    public static function tokens(string $s): array
    {
        $stop = ['the', 'and', 'of', 'for', 'a', 'an', 'in', 'at', 'to', 'ii', 'iii', 'i', 'remote', 'sr', 'jr', 'senior', 'junior', 'lead', 'principal', 'staff'];
        preg_match_all('/[a-z0-9+#]{2,}/', mb_strtolower($s), $m);

        return array_values(array_unique(array_diff($m[0], $stop)));
    }

    private static ?array $roleMap = null;

    /** Title as a set of tags: synonym groups collapse to one tag, other words stay as words. */
    public static function roleTokens(string $title): array
    {
        if (self::$roleMap === null) {
            self::$roleMap = [];
            foreach (config('title_synonyms') as $tag => $phrases) { foreach ($phrases as $ph) { self::$roleMap[mb_strtolower($ph)] = 'r_'.$tag; } }
            uksort(self::$roleMap, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        }
        $t = ' '.preg_replace('/[^\p{L}\p{N}+#\/ \-]+/u', ' ', mb_strtolower($title)).' ';
        $alt = implode('|', array_map(fn ($p) => preg_quote($p, '/'), array_keys(self::$roleMap)));
        $t = preg_replace_callback('/(?<![\p{L}\p{N}])('.$alt.')(?![\p{L}\p{N}])/u', fn ($m) => ' '.self::$roleMap[$m[1]].' ', $t);
        preg_match_all('/[\p{L}\p{N}+#_]{2,}/u', $t, $m);
        $stop = ['the', 'and', 'of', 'for', 'a', 'an', 'in', 'at', 'to', 'ii', 'iii', 'remote', 'sr', 'jr', 'senior', 'junior', 'lead', 'principal', 'staff', 'mid', 'middle', 'intern', 'with', 'new', 'job', 'jobs'];
        $tok = array_values(array_unique(array_diff($m[0], $stop)));
        $domain = array_filter($tok, fn ($x) => in_array($x, ['r_backend', 'r_frontend', 'r_fullstack', 'r_mobile', 'r_devops', 'r_data', 'r_datasci', 'r_dataeng', 'r_qa'], true));
        if ($domain && in_array('engineer', $tok, true) && ! in_array('r_dev', $tok, true)) { $tok[] = 'r_dev'; $tok = array_values(array_diff($tok, ['engineer'])); }

        return $tok;
    }
}

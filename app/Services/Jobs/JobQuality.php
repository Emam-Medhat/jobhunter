<?php

namespace App\Services\Jobs;

use App\Models\Job;
use Illuminate\Support\Facades\DB;

/**
 * quality_score, 0-100: how trustworthy and useful the posting looks. It is NOT completeness_score (fields filled in)
 * and NOT matching_score (fit for one candidate, computed per user by the matching engine).
 * Every criterion is a fixed rule with a fixed weight, so each can be tested. Weights are ours, not an industry standard.
 *   freshness      25  last seen within 7 days 25, within 30 days 15, within 90 days 5, older 0
 *   corroboration  15  listed by 2+ independent source records 15, one record 5
 *   direct_apply   15  https apply link whose host is not a known job board/aggregator 15, https on a board 7, otherwise 0
 *   salary         15  salary stated with a period read from the text 15, salary without a period 7, none 0
 *   structure      15  description has requirement/responsibility sections or 3+ bullet points 15, 1-2 bullets 7, none 0
 *   red_flags      15  starts at 15, minus 8 for each of: asks for a fee/payment, contact only by WhatsApp/Telegram, free-mail only contact (min 0)
 * Freshness depends on the date, so the score is recomputed by jobs:backfill-intelligence --all (and on every save).
 */
class JobQuality
{
    public const WEIGHTS = ['freshness' => 25, 'corroboration' => 15, 'direct_apply' => 15, 'salary' => 15, 'structure' => 15, 'red_flags' => 15];
    private const BOARDS = ['linkedin.com', 'indeed.com', 'glassdoor.com', 'bayt.com', 'naukrigulf.com', 'monster.com', 'ziprecruiter.com', 'jooble.org', 'adzuna.com', 'remotive.com', 'remoteok.com', 'eures.europa.eu', 'usajobs.gov'];

    /** @return array{0:int,1:array<string,int>} */
    public static function score(Job $j, ?int $records = null, $now = null): array
    {
        $now = $now ?? now();
        $records ??= $j->exists ? (int) DB::table('source_job_records')->where('job_id', $j->id)->count() : 0;
        $seen = $j->last_seen_at;
        $days = $seen ? $seen->diffInDays($now, false) : null;
        $text = mb_strtolower(strip_tags((string) $j->description));
        $raw = (string) $j->description;
        $host = strtolower((string) parse_url((string) $j->application_url, PHP_URL_HOST));
        $https = str_starts_with((string) $j->application_url, 'https://');
        $board = collect(self::BOARDS)->contains(fn ($b) => $host === $b || str_ends_with($host, '.'.$b));
        $bullets = preg_match_all('/<li\b|^\s*[-*•]\s+/mu', $raw);
        $sections = (bool) preg_match('/\b(requirements?|qualifications?|responsibilities|what you.ll do|what we.re looking for|skills)\b/u', $text);
        $flags = (int) (bool) preg_match('/(registration|processing|application|training)\s+fee|pay\s+(a\s+)?(fee|deposit)|send\s+money|wire\s+transfer/u', $text)
            + (int) (bool) preg_match('/(whatsapp|telegram)\s+(only|us|me)|contact\s+(us\s+)?(on|via)\s+(whatsapp|telegram)/u', $text)
            + (int) (bool) preg_match('/\b[\w.+-]+@(gmail|yahoo|hotmail|outlook)\.com\b/u', $text);
        $d = [
            'freshness' => $days === null ? 0 : ($days <= 7 ? 25 : ($days <= 30 ? 15 : ($days <= 90 ? 5 : 0))),
            'corroboration' => $records >= 2 ? 15 : ($records === 1 ? 5 : 0),
            'direct_apply' => ! $https ? 0 : ($board ? 7 : 15),
            'salary' => ! $j->salary_max ? 0 : ($j->salary_period ? 15 : 7),
            'structure' => ($sections || $bullets >= 3) ? 15 : ($bullets >= 1 ? 7 : 0),
            'red_flags' => max(0, 15 - 8 * $flags),
        ];

        return [array_sum($d), $d];
    }
}

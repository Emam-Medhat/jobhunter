<?php

namespace App\Services\Matching;

use App\Models\Cv;
use App\Models\User;
use App\Services\Sources\Enricher;
use Illuminate\Support\Carbon;

/** What we know about a candidate for matching: the default CV (as the user corrected it) plus the profile. */
class Candidate
{
    public function __construct(
        public ?int $cvId, public array $skills, public array $titles, public ?float $years, public ?int $seniority,
        public ?string $country, public ?string $relocation, public ?string $remotePref, public array $employmentTypes,
        public ?int $expectedSalary, public ?string $currency, public array $countries,
        public array $targetTitles = [], public ?int $targetSeniority = null, public array $cities = [], public ?string $floorPeriod = null,
    ) {}

    public static function for(User $user): ?self
    {
        $cv = Cv::where('user_id', $user->id)->where('is_default', true)->with('parsed')->first();
        $d = $cv?->parsed?->data ?? [];
        $user->unsetRelation('candidateProfile');   // always the saved state, never a copy cached earlier in the request
        $p = $user->candidateProfile?->load(['skills', 'preferences']);
        $skills = [];
        foreach (array_merge($d['skills'] ?? [], $p ? $p->skills->pluck('name')->all() : []) as $s) {
            foreach (Text::skills((string) $s) as $c => $t) { $skills[$c] = $t; }
            $skills[mb_strtolower(trim((string) $s))] ??= 'other';
        }
        // CV summary and experience descriptions can name skills the skills list left out.
        $extra = ($d['summary'] ?? '').' '.implode(' ', array_column($d['experience'] ?? [], 'description'));
        foreach (Text::skills($extra) as $c => $t) { $skills[$c] = $t; }
        $skills = array_filter($skills, fn ($t, $k) => $k !== '' && mb_strlen($k) <= 60, ARRAY_FILTER_USE_BOTH);
        $titles = array_values(array_filter(array_merge(array_column($d['experience'] ?? [], 'title'), [$p?->current_position, $p?->headline])));
        $targetTitles = array_values(array_filter(array_map('trim', (array) ($p?->preferences?->target_titles ?? [])), fn ($t) => $t !== ''));
        if (! $skills && ! $titles && ! $targetTitles) { return null; }

        $years = self::years($d['experience'] ?? []) ?? ($p?->years_of_experience !== null ? (float) $p->years_of_experience : null);
        $latest = ($d['experience'][0]['title'] ?? null) ?: $p?->current_position;
        $sen = $latest ? Text::seniority($latest) : null;
        $sen ??= $years === null ? null : ($years < 2 ? 1 : ($years < 5 ? 2 : ($years < 10 ? 3 : 4)));
        $country = ($d['location'] ?? '') !== '' ? Enricher::place($d['location'])['country'] : null;
        $country ??= $p?->current_country ? (Enricher::place($p->current_country)['country'] ?? $p->current_country) : null;

        return new self($cv?->id, $skills, $titles, $years, $sen, $country, $p?->relocation_preference, $p?->remote_preference,
            (array) ($p?->preferences?->preferred_employment_types ?? []), $p?->expected_salary ? (int) $p->expected_salary : null, $p?->salary_currency,
            (array) ($p?->preferences?->preferred_countries ?? []), $targetTitles, $p?->preferences?->target_seniority, (array) ($p?->preferences?->preferred_cities ?? []), $p?->preferences?->salary_floor_period);
    }

    /** Years of work covered by the dated CV entries (overlaps counted once). Null when no dates can be read. */
    private static function years(array $exp): ?float
    {
        $iv = [];
        foreach ($exp as $e) {
            $s = self::date($e['start'] ?? ''); $en = preg_match('/present|current|now/i', $e['end'] ?? '') ? Carbon::now() : self::date($e['end'] ?? '');
            if ($s && $en && $en->gte($s)) { $iv[] = [$s->timestamp, $en->timestamp]; }
        }
        if (! $iv) { return null; }
        usort($iv, fn ($a, $b) => $a[0] <=> $b[0]);
        $total = 0; [$cs, $ce] = $iv[0];
        foreach (array_slice($iv, 1) as [$s, $e]) {
            if ($s <= $ce) { $ce = max($ce, $e); } else { $total += $ce - $cs; [$cs, $ce] = [$s, $e]; }
        }
        $total += $ce - $cs;

        return round($total / (365.25 * 86400), 1);
    }

    private static function date(string $s): ?Carbon
    {
        $s = trim($s);
        if (preg_match('/^\d{4}$/', $s)) { return Carbon::create((int) $s, 1, 1); }
        if (preg_match('/^(\d{1,2})\/(\d{4})$/', $s, $m)) { return Carbon::create((int) $m[2], max(1, min(12, (int) $m[1])), 1); }
        try { return $s === '' ? null : Carbon::parse('1 '.$s); } catch (\Throwable) { return null; }
    }

    /** Hash of everything that influences a score. A change means every stored match is stale. */
    public function hash(array $weights): string
    {
        return hash('sha256', json_encode([$this->cvId, $this->skills, $this->titles, $this->years, $this->seniority, $this->country, $this->relocation, $this->remotePref,
            $this->employmentTypes, $this->expectedSalary, $this->currency, $this->countries, $this->targetTitles, $this->targetSeniority, $this->cities, $this->floorPeriod, MatchEngine::VERSION, $weights]));
    }
}

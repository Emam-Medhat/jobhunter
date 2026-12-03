<?php

namespace App\Services\Ai\Features;

use App\Models\Job;
use App\Services\Matching\Text;

/**
 * Rules-based ATS readiness check. It runs locally on the parsed CV, costs nothing and needs no AI provider.
 * It checks what applicant tracking systems commonly need (parseable contact details, standard sections, dated experience, keywords).
 * It does NOT simulate any particular vendor's ATS. Weights are ours.
 */
class AtsRules
{
    public static function run(array $cv, ?Job $job = null, ?string $rawText = null): array
    {
        $checks = [];
        $add = function (string $key, string $label, int $weight, bool $pass, string $fix) use (&$checks) { $checks[] = ['key' => $key, 'label' => $label, 'weight' => $weight, 'pass' => $pass, 'fix' => $pass ? '' : $fix]; };
        $exp = $cv['experience'] ?? [];
        $add('email', 'Email address found', 10, filled($cv['email'] ?? ''), 'Add a plain-text email address at the top.');
        $add('phone', 'Phone number found', 5, filled($cv['phone'] ?? ''), 'Add a phone number.');
        $add('name', 'Name found', 5, filled($cv['full_name'] ?? ''), 'Put your full name at the top.');
        $add('experience', 'Work experience section', 15, count($exp) > 0, 'Add a work experience section with titles and companies.');
        $add('education', 'Education section', 8, count($cv['education'] ?? []) > 0, 'Add an education section.');
        $add('skills', 'Skills section', 12, count($cv['skills'] ?? []) >= 3, 'List at least 3 skills as plain words.');
        $dated = $exp ? count(array_filter($exp, fn ($e) => filled($e['start'] ?? ''))) / count($exp) : 0;
        $add('dates', 'Dates on experience', 10, $exp && $dated >= 0.8, 'Give start and end dates for each role.');
        $described = $exp ? count(array_filter($exp, fn ($e) => mb_strlen((string) ($e['description'] ?? '')) >= 40)) / count($exp) : 0;
        $add('descriptions', 'Roles describe what you did', 10, $exp && $described >= 0.6, 'Describe each role in a few lines.');
        $add('summary', 'Summary present', 5, mb_strlen((string) ($cv['summary'] ?? '')) >= 40, 'Add a 2 to 3 line summary.');
        $len = mb_strlen((string) $rawText);
        if ($rawText !== null) { $add('text_layer', 'Text can be read from the file', 10, $len >= 300, 'The file gives little readable text. Avoid scans and images; export a text PDF or DOCX.'); }
        $missing = [];
        if ($job) {
            $need = array_keys(Text::skills($job->title.' '.(string) $job->description));
            $have = array_map('mb_strtolower', array_keys(Text::skills(json_encode($cv, JSON_UNESCAPED_UNICODE) ?: '')));
            $missing = array_values(array_diff($need, $have));
            $cov = $need ? (count($need) - count($missing)) / count($need) : 1;
            $add('keywords', 'Job keywords covered', 20, $cov >= 0.6, 'Your CV does not show these skills the job names: '.implode(', ', array_slice($missing, 0, 8)).'. Add them only if they are true.');
        }
        $total = array_sum(array_column($checks, 'weight'));
        $got = array_sum(array_map(fn ($c) => $c['pass'] ? $c['weight'] : 0, $checks));

        return ['score' => $total ? (int) round(100 * $got / $total) : 0, 'checks' => $checks, 'missing_keywords' => array_slice($missing, 0, 20), 'method' => 'rules'];
    }
}

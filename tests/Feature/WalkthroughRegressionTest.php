<?php

use App\Models\Job;
use App\Services\Jobs\JobSearch;

it('offers only canonical job types and levels in the filter dropdowns', function () {
    $n = 0;
    $mk = function (string $t, string $x) use (&$n) {
        $n++;
        $j = Job::create(['title' => "WR $n", 'normalized_title' => "wr $n", 'company_name' => 'WRCo', 'application_url' => "https://e.test/wr$n", 'description' => '<p>x</p>', 'fingerprint' => hash('sha256', "wr$n"), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now()]);
        $j->forceFill(['employment_type' => $t, 'experience_level' => $x])->saveQuietly();
    };
    $mk('full_time', 'senior');
    $mk('Full-time (Salary)', 'Experienced');
    $mk('Befristeter arbeitsvertrag', 'Entry');

    $o = JobSearch::options();

    expect($o['employment_types'])->toBe(['full_time'])
        ->and($o['experience_levels'])->toBe(['senior']);
});

it('has no raw PHP braces or HTML entities inside translated strings in views', function () {
    $bad = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $f) {
        if (! str_ends_with($f->getFilename(), '.blade.php')) { continue; }
        $s = file_get_contents($f->getPathname());
        if (preg_match("/(?<!\{)\{ __\(/", $s)) { $bad[] = $f->getFilename().': single-brace __()'; }
        if (preg_match("/__\('[^']*&[a-z]+;/", $s)) { $bad[] = $f->getFilename().': entity inside __()'; }
    }
    expect($bad)->toBe([]);
});

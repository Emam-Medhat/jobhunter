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

it('keeps the change-password field separate from the turn-off-2FA field', function () {
    $u = \App\Models\User::factory()->create(['password' => bcrypt('Str0ngPassw0rd')]);
    $u->forceFill(['two_factor_secret' => 'ABCDEFGHIJKLMNOP', 'two_factor_confirmed_at' => now()])->save();
    $c = Livewire\Livewire::actingAs($u)->test(App\Livewire\Settings\Security::class)->set('current_password', 'Str0ngPassw0rd')->call('disableTwoFactor');
    $c->assertHasErrors('off_password');   // typing in the other form must not count as confirming the turn-off
    expect($u->fresh()->two_factor_confirmed_at)->not->toBeNull();
});

it('maps clear raw job types and leaves length and seniority words alone', function () {
    $m = fn ($t) => \App\Services\Sources\Normalizer::employmentType($t);
    expect($m('Full Time'))->toBe('full_time')->and($m('Vollzeit'))->toBe('full_time')
        ->and($m('Teilzeitbeschäftigung'))->toBe('part_time')->and($m('Befristeter arbeitsvertrag'))->toBe('contract')
        ->and($m('Praktikumsvertrag'))->toBe('internship')->and($m('Freiberufler / selbstständiger'))->toBe('freelance')
        ->and($m('Unbefristeter arbeitsvertrag'))->toBeNull()->and($m('CDI'))->toBeNull()->and($m('Permanent'))->toBeNull()
        ->and($m('Mid'))->toBeNull()->and($m('Experienced'))->toBeNull()->and($m('Student school'))->toBeNull();
});

it('backfills raw job types and reports changed and kept rows', function () {
    foreach (['Full Time', 'Permanent', 'full_time'] as $i => $t) {
        $j = Job::create(['title' => "NB $i", 'normalized_title' => "nb $i", 'company_name' => 'NBCo', 'application_url' => "https://e.test/nb$i", 'description' => '<p>x</p>', 'fingerprint' => hash('sha256', "nb$i"), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now()]);
        $j->forceFill(['employment_type' => $t])->saveQuietly();
    }
    $this->artisan('jobs:normalize-employment-type')->expectsOutputToContain('Rows changed: 1. Rows left as they were: 1.')->assertSuccessful();
    expect(Job::where('employment_type', 'Full Time')->count())->toBe(0)->and(Job::where('employment_type', 'Permanent')->count())->toBe(1);
});

it('guides an account with no company instead of showing a post form that ends in a 403', function () {
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    $u = \App\Models\User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(\App\Models\User::ROLE_CANDIDATE);
    $this->actingAs($u)->get('/employer/jobs')->assertOk()->assertSee('employer-needs-company', false)->assertDontSee('employer-post-form', false);
});

it('shows the company form error for a bad website, not only for the name', function () {
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    $u = \App\Models\User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(\App\Models\User::ROLE_CANDIDATE);
    $this->actingAs($u);
    Livewire\Livewire::test(App\Livewire\Employer\Dashboard::class)->set('name', 'Acme Test')->set('website', 'not a url')->call('createCompany')->assertHasErrors('website')->assertSee('website');
});

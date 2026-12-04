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

it('lets an employer edit a live posting in place without losing its applications', function () {
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    $u = \App\Models\User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(\App\Models\User::ROLE_CANDIDATE);
    $c = \App\Models\Company::create(['name' => 'EditCo', 'normalized_name' => 'editco', 'owner_user_id' => $u->id]);
    $other = \App\Models\User::factory()->create();
    $c2 = \App\Models\Company::create(['name' => 'OtherCo', 'normalized_name' => 'otherco', 'owner_user_id' => $other->id]);
    $desc = 'A long enough description for the posting, about forty characters at least.';
    $mk = fn ($co, $uid, $n) => \App\Models\Job::create(['title' => "Typo $n", 'normalized_title' => "typo $n", 'company_id' => $co->id, 'company_name' => $co->name, 'application_url' => "https://e.test/ed$n", 'description' => '<p>x</p>', 'fingerprint' => hash('sha256', "ed$n"), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'posted_by_user_id' => $uid]);
    $job = $mk($c, $u->id, 1); $foreign = $mk($c2, $other->id, 2);
    \App\Models\Application::create(['user_id' => $u->id, 'job_id' => $job->id, 'title' => 'Typo 1', 'company_name' => 'EditCo']);

    $lw = Livewire\Livewire::actingAs($u)->test(App\Livewire\Employer\Jobs::class)->call('startEdit', $job->id)
        ->assertSet('title', 'Typo 1')->set('title', 'Fixed title')->set('description', $desc)->call('post')->assertHasNoErrors()->assertSet('editingId', null);
    expect($job->fresh()->title)->toBe('Fixed title')->and($job->fresh()->status)->toBe('active')->and(\App\Models\Application::where('job_id', $job->id)->count())->toBe(1);
    $caught = null;
    try {
        $t = Livewire\Livewire::actingAs($u)->test(App\Livewire\Employer\Jobs::class)->call('startEdit', $foreign->id);   // another company's job
        $t->set('title', 'Hijacked title')->set('description', $desc)->set('application_url', 'https://e.test/x')->call('post');
    } catch (\Throwable $e) { $caught = $e; }
    expect($foreign->fresh()->title)->toBe('Typo 2');
});

it('sends an account without a company from the applicants page back to the employer page', function () {
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    $u = \App\Models\User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(\App\Models\User::ROLE_CANDIDATE);
    $this->actingAs($u)->get('/employer/candidates')->assertRedirect(route('employer.dashboard'));
});

it('labels the employer sidebar link by what is inside once the account has a company', function () {
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    $u = \App\Models\User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(\App\Models\User::ROLE_CANDIDATE);
    $this->actingAs($u)->get('/dashboard')->assertSee('Hire on this site');
    \App\Models\Company::create(['name' => 'LabelCo', 'normalized_name' => 'labelco', 'owner_user_id' => $u->id]);
    $this->actingAs($u)->get('/dashboard')->assertDontSee('Hire on this site')->assertSee('Your postings');
});

it('does not let a third party open or mark read another pair\'s conversation through the open action', function () {
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    [$a, $b, $x] = [\App\Models\User::factory()->create(['email_verified_at' => now()]), \App\Models\User::factory()->create(['email_verified_at' => now()]), \App\Models\User::factory()->create(['email_verified_at' => now()])];
    foreach ([$a, $b, $x] as $u) { $u->assignRole(\App\Models\User::ROLE_CANDIDATE); }
    $conv = \App\Models\Conversation::create(['candidate_id' => $a->id, 'employer_id' => $b->id, 'last_message_at' => now()]);
    $msg = \App\Models\Message::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'body' => 'private words']);

    $t = Livewire\Livewire::actingAs($x)->test(App\Livewire\Messaging\Inbox::class)->call('open', $conv->id);
    $t->assertNotFound();
    expect($t->get('conversation'))->not->toBe($conv->id);
    $t->assertDontSee('private words');
    expect($msg->fresh()->read_at ?? null)->toBeNull();

    // a missing id answers the same way as an existing foreign one
    Livewire\Livewire::actingAs($x)->test(App\Livewire\Messaging\Inbox::class)->call('open', 987654)->assertNotFound();
});

it('keeps the report box open when the report is rejected, so the error is visible', function () {
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    [$a, $b] = [\App\Models\User::factory()->create(['email_verified_at' => now()]), \App\Models\User::factory()->create(['email_verified_at' => now()])];
    foreach ([$a, $b] as $u) { $u->assignRole(\App\Models\User::ROLE_CANDIDATE); }
    $conv = \App\Models\Conversation::create(['candidate_id' => $a->id, 'employer_id' => $b->id, 'last_message_at' => now()]);
    $m = \App\Models\Message::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'body' => 'report me']);
    $t = Livewire\Livewire::actingAs($b)->test(App\Livewire\Messaging\Inbox::class)->call('open', $conv->id);
    expect($t->html())->not->toMatch('/<details class="sf-report"[^>]*\sopen/');
    $t->call('reportMessage', $m->id)->assertHasErrors(['report.message-'.$m->id]);   // no reason given
    expect($t->html())->toMatch('/<details class="sf-report"[^>]*\sopen/');
});

it('shows a thread oldest first and keeps the newest messages when it is long', function () {
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    [$a, $b] = [\App\Models\User::factory()->create(['email_verified_at' => now()]), \App\Models\User::factory()->create(['email_verified_at' => now()])];
    foreach ([$a, $b] as $u) { $u->assignRole(\App\Models\User::ROLE_CANDIDATE); }
    $conv = \App\Models\Conversation::create(['candidate_id' => $a->id, 'employer_id' => $b->id, 'last_message_at' => now()]);
    foreach (['Question first', 'Answer second', 'Thanks third'] as $i => $body) {
        \App\Models\Message::create(['conversation_id' => $conv->id, 'sender_id' => $i % 2 ? $b->id : $a->id, 'body' => $body]);
    }
    Livewire\Livewire::actingAs($a)->test(App\Livewire\Messaging\Inbox::class)->call('open', $conv->id)->assertSeeInOrder(['Question first', 'Answer second', 'Thanks third']);

    for ($i = 1; $i <= 205; $i++) {
        \App\Models\Message::create(['conversation_id' => $conv->id, 'sender_id' => $a->id, 'body' => "bulk-$i-end"]);
    }
    $t = Livewire\Livewire::actingAs($a)->test(App\Livewire\Messaging\Inbox::class)->call('open', $conv->id);
    $t->assertSee('bulk-205-end')->assertDontSee('Question first')->assertSeeInOrder(['bulk-6-end', 'bulk-7-end', 'bulk-205-end']);
});

it('does not claim an employer-created company is listed because of jobs or a registry record', function () {
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();
    $u = \App\Models\User::factory()->create(['email_verified_at' => now()]);
    $u->assignRole(\App\Models\User::ROLE_CANDIDATE);
    $mine = \App\Models\Company::create(['name' => 'Made By Employer', 'normalized_name' => 'made by employer', 'owner_user_id' => $u->id, 'discovery_source' => 'employer']);
    $imported = \App\Models\Company::create(['name' => 'Imported Co', 'normalized_name' => 'imported co', 'discovery_source' => 'no_brreg']);
    $this->actingAs($u)->get(route('companies.show', $mine))->assertSee('added by its employer on this site')->assertDontSee('public registry record on file');
    $this->actingAs($u)->get(route('companies.show', $imported))->assertSee('public registry record on file')->assertDontSee('added by its employer');
});

<?php

use App\Models\Application;
use App\Support\Labels;

/** Every stored status word has one label set, translated at view time; no raw word reaches an admin view. */

it('has an Arabic label for every status word and every application stage', function () {
    $ar = json_decode(file_get_contents(base_path('lang/ar.json')), true);
    foreach (Labels::SETS as $set => $words) {
        foreach ($words as $value => $english) {
            expect($ar)->toHaveKey($english);
            app()->setLocale('ar'); $label = Labels::label($set, $value); app()->setLocale('en');
            if ($set !== 'review_source') { expect($label)->not->toBe($english)->and($label)->not->toBe($value); }
            expect(Labels::label($set, $value))->toBe($english);   // English stays as it is
        }
    }
    foreach (Application::STAGES as $english) { expect($ar)->toHaveKey($english); }
    foreach (['Unknown', 'Yes', 'No'] as $k) { expect($ar)->toHaveKey($k); }
    expect(Labels::label('invoice', 'refunded'))->toBe('Unknown')->and(Labels::label('invoice', null))->toBe('Unknown');
});

it('covers every value the code writes to these columns', function () {
    // values written by the services (Billing, Moderation, SourceRunner, ScheduledTaskRecorder, verification, enrichment)
    $written = ['subscription' => ['active', 'canceled'], 'invoice' => ['open', 'paid', 'void'], 'report' => ['open', 'hidden', 'dismissed', 'deleted'],
        'verification' => ['pending', 'approved', 'rejected'], 'scheduler' => ['finished', 'failed', 'skipped'], 'run' => ['success', 'failure', 'rate_limited', 'skipped', 'running'], 'review' => ['pending', 'dismissed', 'resolved'], 'ai' => ['ok', 'failed'], 'ai_error' => ['not_configured', 'rate_limited', 'transient', 'permanent', 'invalid_output'],
        'job' => ['active', 'closed', 'expired'], 'ai_status' => ['queued', 'running', 'ok', 'failed', 'not_configured'],
        'interview_kind' => ['phone', 'video', 'onsite', 'take_home'], 'interview_outcome' => ['pending', 'passed', 'failed', 'cancelled'],
        'application_event' => ['created', 'stage_changed'], 'source' => ['active', 'expired', 'finished', 'pending', 'pending_credentials', 'skipped', 'working'],
        'credentials' => ['not_required', 'configured', 'missing'], 'health' => ['database', 'queue', 'scheduler', 'storage', 'mail'],
        'moderation_type' => ['post', 'comment', 'message'], 'english_level' => ['none', 'basic', 'intermediate', 'advanced', 'fluent', 'native'],
        'remote_pref' => ['remote', 'hybrid', 'onsite', 'any'], 'relocation' => ['yes', 'no', 'maybe'], 'workplace' => ['remote', 'hybrid', 'onsite'],
        'employment' => ['full_time', 'part_time', 'contract', 'freelance', 'internship'], 'experience' => ['internship', 'junior', 'mid', 'senior', 'lead'],
        'ai_feature' => ['ats_ai', 'skills_gap', 'interview_prep', 'application_assist', 'rerank']];
    foreach ($written as $set => $values) { foreach ($values as $v) { expect(Labels::SETS[$set])->toHaveKey($v); } }
});

it('no admin view prints a stored status, outcome or stage word directly', function () {
    $bad = [];
    foreach (glob(base_path('resources/views/livewire/admin/*.blade.php')) as $f) {
        foreach (file($f) as $n => $line) {
            if (preg_match('/\{\{ ?\$[a-zA-Z_\[\]\'>?-]+->(status|outcome|stage|error_kind) ?\}\}/', $line) || preg_match('/\(\{\{ ?\$[a-z]+->error_kind ?\}\}\)/', $line) || preg_match("/\{\{ ?\\\$[a-z]+\['last'\]\?->status/", $line) || preg_match("/'yes' : 'no'/", $line)) { $bad[] = str_replace(base_path().'/', '', $f).':'.($n + 1); }
        }
    }
    expect($bad)->toBe([]);
});

it('shows Arabic status labels on the real admin pages', function () {
    $owner = makeUser('super_admin'); $owner->forceFill(['locale' => 'ar'])->save();
    $u = makeUser('candidate');
    \Illuminate\Support\Facades\DB::table('plans')->updateOrInsert(['code' => 'free'], ['name' => 'Free', 'monthly_ai_credits' => 0, 'max_cvs' => 3, 'created_at' => now(), 'updated_at' => now()]);
    $plan = \App\Models\Plan::where('code', 'free')->first();
    \Illuminate\Support\Facades\DB::table('subscriptions')->insert(['user_id' => $u->id, 'plan_id' => $plan->id, 'status' => 'active', 'source' => 'internal', 'starts_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
    $html = $this->actingAs($owner)->get(route('admin.plans'))->assertOk()->getContent();
    expect($html)->toContain('نشط')->toContain('مجانية')->not->toContain('>active<');
});

it('no candidate, employer, social or public view prints a stored word directly', function () {
    $files = array_merge(
        glob(base_path('resources/views/livewire/candidate/*.blade.php')),
        glob(base_path('resources/views/livewire/employer/*.blade.php')),
        glob(base_path('resources/views/livewire/social/*.blade.php')),
        glob(base_path('resources/views/livewire/messaging/*.blade.php')),
        [base_path('resources/views/welcome.blade.php'), base_path('resources/views/profile/public.blade.php')]
    );
    $bad = [];
    foreach ($files as $f) {
        foreach (file($f) as $n => $line) {
            // a bare {{ ... }} of a stored enum column, not an attribute value like data-status="..."
            if (preg_match('/(?<!=")\{\{ ?\$[a-zA-Z_\[\]\'>?-]+->(status|outcome|employment_type|workplace_type|experience_level|proficiency|kind|visibility|seniority|credentials_status) ?\}\}/', $line)
                || preg_match('/ucfirst\(/', $line) || str_contains($line, "str_replace('_', ' '")) {
                $bad[] = str_replace(base_path().'/', '', $f).':'.($n + 1);
            }
        }
    }
    expect($bad)->toBe([]);
});

it('shows Arabic labels, not the stored word, on a real candidate job page', function () {
    $ar = json_decode(file_get_contents(base_path('lang/ar.json')), true);
    $job = \App\Models\Job::create([
        'title' => 'Arabic Label Job', 'normalized_title' => 'arabic label job', 'company_name' => 'Acme', 'location' => 'Cairo, Egypt',
        'application_url' => 'https://example.com/ar/label/1', 'fingerprint' => hash('sha256', 'arlabel'.microtime()),
        'status' => 'active', 'workplace_type' => 'remote', 'employment_type' => 'full_time', 'experience_level' => 'senior',
        'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now(),
    ]);
    $c = makeUser('candidate'); $c->forceFill(['locale' => 'ar'])->save();

    $html = $this->actingAs($c)->get(route('jobs.show', $job))->assertOk()->getContent();

    expect($html)->toContain($ar['Remote'])->toContain($ar['Full time'])->toContain($ar['Senior'])
        ->not->toContain('>remote<')->not->toContain('>full_time<')->not->toContain('>senior<')
        ->not->toContain('Not stated by the source');
});

it('shows the Arabic AI feature name on the admin AI usage page, never the code', function () {
    $ar = json_decode(file_get_contents(base_path('lang/ar.json')), true);
    $owner = makeUser('super_admin'); $owner->forceFill(['locale' => 'ar'])->save();
    \Illuminate\Support\Facades\DB::table('ai_results')->insert(['user_id' => $owner->id, 'feature' => 'ats_ai', 'status' => 'ok', 'credits_charged' => 1, 'input_hash' => 'h1', 'created_at' => now(), 'updated_at' => now()]);
    \Illuminate\Support\Facades\DB::table('ai_usage_logs')->insert(['feature' => 'ats_ai', 'provider' => 'gemini', 'model' => 'x', 'outcome' => 'ok', 'attempt' => 1, 'fallback' => false, 'created_at' => now()]);

    $html = $this->actingAs($owner)->get(route('admin.ai-usage'))->assertOk()->getContent();

    expect($html)->toContain($ar['AI ATS review'])->not->toContain('ats_ai');
});

it('writes a stored duration in words, rounded, in both languages', function () {
    app()->setLocale('en');
    expect(\App\Support\Durations::format(16500))->toBe('17 seconds')
        ->and(\App\Support\Durations::format(87000))->toBe('1 minute')
        ->and(\App\Support\Durations::format(null))->toBe('-');
    app()->setLocale('ar');
    expect(\App\Support\Durations::format(16500))->toBe('17 ثانية')
        ->and(\App\Support\Durations::format(90000))->toBe('دقيقتان');
    app()->setLocale('en');
});

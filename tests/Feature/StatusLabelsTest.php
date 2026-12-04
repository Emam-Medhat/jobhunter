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
        'verification' => ['pending', 'approved', 'rejected'], 'scheduler' => ['finished', 'failed', 'skipped'], 'run' => ['success', 'failure', 'rate_limited', 'skipped', 'running'], 'review' => ['pending', 'dismissed', 'resolved'], 'ai' => ['ok', 'failed'], 'ai_error' => ['not_configured', 'rate_limited', 'transient', 'permanent', 'invalid_output']];
    foreach ($written as $set => $values) { foreach ($values as $v) { expect(Labels::SETS[$set])->toHaveKey($v); } }
});

it('no admin view prints a stored status, outcome or stage word directly', function () {
    $bad = [];
    foreach (glob(base_path('resources/views/livewire/admin/*.blade.php')) as $f) {
        foreach (file($f) as $n => $line) {
            if (preg_match('/\{\{ ?\$[a-zA-Z_\[\]\'>?-]+->(status|outcome|stage|error_kind) ?\}\}/', $line) || preg_match('/\(\{\{ ?\$[a-z]+->error_kind ?\}\}\)/', $line) || preg_match("/\{\{ ?\\\$[a-z]+\['last'\]\?->status/", $line) || preg_match("/'yes' : 'no'/", $line)) { $bad[] = basename($f).':'.($n + 1); }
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

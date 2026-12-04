<?php

use App\Livewire\Candidate\CompanyDetail;
use App\Livewire\Candidate\Market;
use App\Models\Company;
use App\Models\Cv;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Ai\Features\AiFeatures;
use App\Services\Billing\Billing;
use Livewire\Livewire;

/**
 * Audit of the entitlement surface: every claim a plan makes is either enforced
 * at the point of use or not claimed at all. Nothing here calls an AI provider.
 */
it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toBe('jobhunter_test');
});

function planWith(string $code, ?array $features, int $credits = 0, int $maxCvs = 3): Plan
{
    return Plan::updateOrCreate(['code' => $code], [
        'name' => ucfirst($code), 'features' => $features, 'monthly_ai_credits' => $credits, 'max_cvs' => $maxCvs, 'currency' => 'USD', 'price_cents' => null,
    ]);
}

it('enforces every AI feature against the plan, one by one', function () {
    $user = makeUser('candidate');
    planWith('free', ['ats_ai'], 0, 3);
    planWith('narrow', ['ats_ai'], 50, 10);

    foreach (array_keys(AiFeatures::LABELS) as $feature) {
        expect(Billing::allows($user->fresh(), $feature))->toBe($feature === 'ats_ai', "free plan gate wrong for {$feature}");
    }

    Billing::assign($user->fresh(), Plan::where('code', 'narrow')->first(), null);
    foreach (array_keys(AiFeatures::LABELS) as $feature) {
        expect(Billing::allows($user->fresh(), $feature))->toBe($feature === 'ats_ai', "narrow plan gate wrong for {$feature}");
    }

    planWith('everything', null, 100, 50);
    Billing::assign($user->fresh(), Plan::where('code', 'everything')->first(), null);
    foreach (array_keys(AiFeatures::LABELS) as $feature) {
        expect(Billing::allows($user->fresh(), $feature))->toBeTrue("everything plan should allow {$feature}");
    }
});

it('refuses a paid AI feature for a free user before any provider call', function () {
    $user = makeUser('candidate');
    planWith('free', ['ats_ai'], 0, 3);
    $cv = Cv::create(['user_id' => $user->id, 'version' => 1, 'label' => 'Gate CV', 'original_name' => 'a.pdf', 'storage_path' => 'x', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => str_repeat('c', 64), 'is_default' => true]);
    $cv->parsed()->create(['cv_id' => $cv->id, 'data' => ['skills' => ['php']], 'parser_version' => 'test-1']);
    $job = \App\Models\Job::create(['title' => 'Gate Job', 'normalized_title' => 'gate job', 'company_name' => 'Gate Co', 'status' => 'active', 'description' => 'x', 'application_url' => 'https://gate.test/1', 'fingerprint' => str_repeat('e', 64), 'first_discovered_at' => now(), 'last_seen_at' => now()]);

    expect(fn () => \App\Services\Ai\AiTasks::request($user->fresh(), 'interview_prep', $cv->fresh(), $job, ''))
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    expect(\App\Models\AiResult::count())->toBe(0);
});

it('raises the CV cap when the plan changes', function () {
    $user = makeUser('candidate');
    planWith('free', ['ats_ai'], 0, 1);
    planWith('pro', null, 50, 3);

    expect(Billing::maxCvs($user->fresh()))->toBe(1);

    Billing::assign($user->fresh(), Plan::where('code', 'pro')->first(), null);
    expect(Billing::maxCvs($user->fresh()))->toBe(3);
});

it('keeps a candidate out of the admin area and lets staff in', function () {
    $candidate = makeUser('candidate');
    $admin = makeUser('admin');
    $super = makeUser('super_admin');

    $this->actingAs($candidate)->get('/admin')->assertForbidden();
    $this->actingAs($candidate)->get('/admin/plans')->assertForbidden();
    $this->actingAs($admin)->get('/admin')->assertOk();
    $this->actingAs($super)->get('/admin')->assertOk();
});

it('reserves super-admin actions for super admins, not every staff member', function () {
    $admin = makeUser('admin');
    $super = makeUser('super_admin');
    $company = Company::create(['name' => 'Rbac Fixture Co', 'normalized_name' => 'rbac fixture co']);

    Livewire::actingAs($admin)->test(CompanyDetail::class, ['company' => $company])
        ->call('lookup', 'wikidata')
        ->assertStatus(403);

    Livewire::actingAs($admin)->test(Market::class)
        ->call('compute')
        ->assertStatus(403);

    Livewire::actingAs($super)->test(CompanyDetail::class, ['company' => $company])
        ->call('setTab', 'about')
        ->assertSeeHtml('data-testid="admin-lookup"');
});

it('never shows a plan price it does not have', function () {
    planWith('free', ['ats_ai'], 0, 3);
    planWith('pro', null, 50, 10);
    foreach (Plan::all() as $plan) {
        expect($plan->price_cents)->toBeNull();
    }

    $user = makeUser('candidate');
    Billing::assign($user, Plan::where('code', 'pro')->first(), null);
    $sub = Subscription::where('user_id', $user->id)->where('status', 'active')->firstOrFail();
    $inv = Billing::issueInvoice($sub);

    expect($inv->amount_cents)->toBeNull();
    expect($inv->currency)->toBe('USD');
});

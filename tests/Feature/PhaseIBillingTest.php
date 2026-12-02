<?php

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Billing\Billing;
use Database\Seeders\PlanSeeder;

beforeEach(fn () => (new PlanSeeder)->run());

it('a user with no subscription is on the free plan with its limits', function () {
    $u = makeUser('candidate');
    expect(Billing::planFor($u)->code)->toBe('free')
        ->and(Billing::maxCvs($u))->toBe(3)
        ->and(Billing::allows($u, 'ats_ai'))->toBeTrue()
        ->and(Billing::allows($u, 'skills_gap'))->toBeFalse();
});

it('assigning a plan activates it, grants its monthly credits once, and cancels the previous plan', function () {
    $u = makeUser('candidate'); $admin = makeUser('super_admin');
    $pro = Plan::where('code', 'pro')->first();
    $sub = Billing::assign($u, $pro, $admin->id);

    expect(Billing::planFor($u)->code)->toBe('pro')
        ->and(Billing::allows($u, 'skills_gap'))->toBeTrue()
        ->and(Billing::maxCvs($u))->toBe(10)
        ->and(\App\Services\Ai\AiCredits::balance($u->id))->toBe(50)
        ->and($sub->isActive())->toBeTrue();

    $premium = Plan::where('code', 'premium')->first();
    Billing::assign($u, $premium, $admin->id);
    expect(Billing::planFor($u)->code)->toBe('premium')
        ->and(Subscription::where('user_id', $u->id)->where('status', 'canceled')->count())->toBe(1)
        ->and(\App\Services\Ai\AiCredits::balance($u->id))->toBe(250);   // 50 + 200
});

it('an expired subscription no longer counts', function () {
    $u = makeUser('candidate');
    $pro = Plan::where('code', 'pro')->first();
    $sub = Billing::assign($u, $pro, null, 30);
    $sub->forceFill(['ends_at' => now()->subDay()])->save();
    expect(Billing::planFor($u)->code)->toBe('free');
});

it('invoices are internal records: issued with the plan price (null while undecided), paid and void by hand', function () {
    $u = makeUser('candidate');
    $sub = Billing::assign($u, Plan::where('code', 'pro')->first(), null);
    $inv = Billing::issueInvoice($sub, 'first period');

    expect($inv->number)->toStartWith('INV-'.now()->format('Y').'-')
        ->and($inv->amount_cents)->toBeNull()          // no final price exists by design
        ->and($inv->status)->toBe('open');

    Billing::markPaid($inv);
    expect($inv->fresh()->status)->toBe('paid')->and($inv->fresh()->paid_at)->not->toBeNull();

    $inv2 = Billing::issueInvoice($sub);
    Billing::void($inv2);
    expect($inv2->fresh()->status)->toBe('void')
        ->and(Invoice::where('user_id', $u->id)->count())->toBe(2);
});

it('plans carry no final prices', function () {
    expect(Plan::whereNotNull('price_cents')->count())->toBe(0);
});

it('the plan feature gate blocks a free user from a paid AI feature before any AI call', function () {
    $u = makeUser('candidate');
    $cv = \App\Models\Cv::create(['user_id' => $u->id, 'version' => 1, 'original_name' => 'c.pdf', 'storage_path' => 'cvs/x.pdf', 'mime' => 'application/pdf', 'size_bytes' => 10, 'sha256' => hash('sha256', 'x'), 'extraction_status' => 'ok', 'extracted_text' => 'Fixture CV text for the plan gate test.']);
    $cv->parsed()->create(['data' => ['summary' => 'fixture', 'experience' => [], 'education' => [], 'skills' => [], 'languages' => [], 'projects' => [], 'certifications' => [], 'contact' => []], 'parser_version' => 'test']);
    $job = \App\Models\Job::create(['title' => 'Gate Job', 'normalized_title' => 'gate job', 'company_name' => 'JobCo', 'location' => 'Cairo, Egypt', 'workplace_type' => 'onsite', 'application_url' => 'https://e.test/gate',
        'description' => '<p>Fixture.</p>', 'fingerprint' => hash('sha256', 'gatejob'), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now()]);
    try {
        \App\Services\Ai\AiTasks::request($u, 'interview_prep', $cv, $job, '');
        $this->fail('expected a plan gate');
    } catch (\Illuminate\Validation\ValidationException $e) {
        expect($e->errors()['ai'][0])->toContain('plan');
    }
    expect(\App\Models\AiResult::count())->toBe(0);   // nothing was queued, nothing charged
});

it('the CV limit from the plan blocks the upload beyond the maximum', function () {
    $u = makeUser('candidate');
    foreach (range(1, 3) as $i) {
        \App\Models\Cv::create(['user_id' => $u->id, 'version' => $i, 'original_name' => "c{$i}.pdf", 'storage_path' => "cvs/x{$i}.pdf", 'mime' => 'application/pdf', 'size_bytes' => 10, 'sha256' => hash('sha256', "x{$i}")]);
    }
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Cvs::class)
        ->set('file', \Illuminate\Http\UploadedFile::fake()->create('cv4.pdf', 10, 'application/pdf'))
        ->call('saveCv')
        ->assertHasErrors('file');
    expect(\App\Models\Cv::where('user_id', $u->id)->count())->toBe(3);
});

it('admin plans page assigns and cancels a subscription, audited', function () {
    $admin = makeUser('super_admin'); $u = makeUser('candidate');
    Livewire\Livewire::actingAs(makeUser('candidate'))->test(\App\Livewire\Admin\Plans::class)->assertStatus(403);
    Livewire\Livewire::actingAs($admin)->test(\App\Livewire\Admin\Plans::class)
        ->set('assignEmail', $u->email)->set('assignPlan', 'pro')->call('assign')
        ->assertSet('message', fn ($m) => str_contains($m, 'is now on pro'));
    $sub = Subscription::where('user_id', $u->id)->first();
    expect($sub->plan->code)->toBe('pro')
        ->and(\App\Models\AuditLog::where('action', 'billing.plan_assigned')->count())->toBe(1);
    Livewire\Livewire::actingAs($admin)->test(\App\Livewire\Admin\Plans::class)->call('cancel', $sub->id);
    expect($sub->fresh()->status)->toBe('canceled');
});

it('admin invoices page issues, marks paid and voids, all audited', function () {
    $admin = makeUser('super_admin'); $u = makeUser('candidate');
    $sub = Billing::assign($u, Plan::where('code', 'pro')->first(), $admin->id);
    Livewire\Livewire::actingAs(makeUser('candidate'))->test(\App\Livewire\Admin\Invoices::class)->assertStatus(403);
    Livewire\Livewire::actingAs($admin)->test(\App\Livewire\Admin\Invoices::class)->call('issue', $sub->id);
    $inv = Invoice::where('user_id', $u->id)->first();
    expect($inv)->not->toBeNull()->and($inv->status)->toBe('open');
    Livewire\Livewire::actingAs($admin)->test(\App\Livewire\Admin\Invoices::class)->call('markPaid', $inv->id);
    expect($inv->fresh()->status)->toBe('paid');
    expect(\App\Models\AuditLog::whereIn('action', ['billing.invoice_issued', 'billing.invoice_paid'])->count())->toBe(2);
});

it('the candidate plan page shows the current plan and own invoices only', function () {
    $a = makeUser('candidate'); $b = makeUser('candidate');
    $sub = Billing::assign($a, Plan::where('code', 'pro')->first(), null);
    $inv = Billing::issueInvoice($sub);
    $this->actingAs($a)->get('/plan')->assertSee('Pro')->assertSee($inv->number)->assertSee('Prices are not decided yet');
    $this->actingAs($b)->get('/plan')->assertSee('Free')->assertDontSee($inv->number);
});

it('the plan page shows every plan with limits and a clear rights and trial-credits notice', function () {
    $u = makeUser('candidate');
    $admin = makeUser('super_admin');
    Billing::assign($u, Plan::where('code', 'pro')->first(), $admin->id);
    $this->actingAs($u)->get('/plan')
        ->assertOk()
        ->assertSee('Compare plans')
        ->assertSee('Free')->assertSee('Pro')->assertSee('Premium')
        ->assertSee('trial credits')
        ->assertSee('Your rights')
        ->assertSee('Nothing is charged');
});

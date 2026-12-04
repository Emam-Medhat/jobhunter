<?php

use App\Livewire\Admin\Verifications;
use App\Livewire\Candidate\CompanyDetail;
use App\Livewire\Employer\CompanyProfile;
use App\Models\Company;
use App\Models\EmployerMember;
use App\Models\EmployerVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Phase EV1: an employer asks, an admin decides, and approval is the only thing that sets verified_at. */

function evEmployer(string $name = 'Verify Fixture Co'): array
{
    $u = User::factory()->create();
    $c = Company::create(['name' => $name, 'normalized_name' => mb_strtolower($name), 'owner_user_id' => $u->id, 'claimed_at' => now()]);
    EmployerMember::create(['company_id' => $c->id, 'user_id' => $u->id, 'role' => 'owner']);

    return [$u, $c];
}

it('lets an employer ask for verification, once', function () {
    [$employer, $company] = evEmployer();

    Livewire::actingAs($employer)->test(CompanyProfile::class)
        ->set('verificationMessage', 'We are the real employer and can confirm the domain.')
        ->call('requestVerification')
        ->assertSet('verificationNote', 'Request sent. An admin reviews it before the badge appears.');

    expect(EmployerVerification::count())->toBe(1)
        ->and(EmployerVerification::first()->status)->toBe('pending')
        ->and($company->fresh()->verified_at)->toBeNull();   // asking is not verification

    Livewire::actingAs($employer)->test(CompanyProfile::class)->call('requestVerification')
        ->assertSet('verificationNote', 'A request is already waiting for review.');
    expect(EmployerVerification::count())->toBe(1);
});

it('shows the pending state to the employer instead of the form', function () {
    [$employer] = evEmployer();
    Livewire::actingAs($employer)->test(CompanyProfile::class)->call('requestVerification');

    Livewire::actingAs($employer)->test(CompanyProfile::class)
        ->assertSee('Your request is waiting for an admin to review it.')
        ->assertDontSee('Request verification');
});

it('sets verified_at only when an admin approves, and shows the badge', function () {
    [$employer, $company] = evEmployer('Approve Fixture Ltd');
    Livewire::actingAs($employer)->test(CompanyProfile::class)->call('requestVerification');
    $request = EmployerVerification::sole();

    $admin = makeUser('admin');
    Livewire::actingAs($admin)->test(Verifications::class)
        ->assertSee('Approve Fixture Ltd')
        ->set('note', 'Checked the company domain and the employer email.')
        ->call('approve', $request->id)
        ->assertSet('message', 'Approved. The company now shows the verified badge.');

    $company->refresh();
    expect($request->fresh()->status)->toBe('approved')
        ->and($request->fresh()->reviewed_by)->toBe($admin->id)
        ->and($company->verified_at)->not->toBeNull()
        ->and(DB::table('audit_logs')->where('action', 'employer.verification_approved')->count())->toBe(1);

    Livewire::actingAs(makeUser())->test(CompanyDetail::class, ['company' => $company])
        ->assertSee('Verified');
});

it('rejects without verifying and tells the employer why', function () {
    [$employer, $company] = evEmployer('Reject Fixture Ltd');
    Livewire::actingAs($employer)->test(CompanyProfile::class)->call('requestVerification');
    $request = EmployerVerification::sole();

    Livewire::actingAs(makeUser('admin'))->test(Verifications::class)
        ->set('note', 'We could not match the sender to the company.')
        ->call('reject', $request->id)
        ->assertSet('message', 'Rejected. The company is not verified and the employer sees why.');

    expect($request->fresh()->status)->toBe('rejected')
        ->and($company->fresh()->verified_at)->toBeNull();

    Livewire::actingAs($employer)->test(CompanyProfile::class)
        ->assertSee('Your last request was not approved.')
        ->assertSee('We could not match the sender to the company.');
});

it('keeps the queue and the decision to staff only', function () {
    [$employer] = evEmployer('Guarded Fixture Ltd');
    Livewire::actingAs($employer)->test(CompanyProfile::class)->call('requestVerification');
    $request = EmployerVerification::sole();

    // The route gate: a signed-in candidate gets 403 on the admin page.
    $candidate = makeUser();
    $this->actingAs($candidate)->get('/admin/verifications')->assertForbidden();

    // And the component guard behind it: even called directly, nothing is approved.
    try {
        Livewire::actingAs($candidate)->test(Verifications::class)->call('approve', $request->id);
    } catch (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
        expect($e->getStatusCode())->toBeIn([403, 404]);
    }
    expect($request->fresh()->status)->toBe('pending')
        ->and($request->company->fresh()->verified_at)->toBeNull();
});

it('refuses to decide the same request twice', function () {
    [$employer, $company] = evEmployer('Twice Fixture Ltd');
    Livewire::actingAs($employer)->test(CompanyProfile::class)->call('requestVerification');
    $request = EmployerVerification::sole();

    $admin = makeUser('admin');
    Livewire::actingAs($admin)->test(Verifications::class)->call('approve', $request->id);
    Livewire::actingAs($admin)->test(Verifications::class)->call('approve', $request->id)->assertStatus(404);

    expect(EmployerVerification::sole()->status)->toBe('approved')
        ->and($company->fresh()->verified_at)->not->toBeNull();
});

it('leaves verified_at alone for a company nobody approved', function () {
    [, $company] = evEmployer('Untouched Fixture Ltd');

    expect($company->verified_at)->toBeNull();

    EmployerVerification::create(['company_id' => $company->id, 'requested_by' => $company->owner_user_id, 'status' => 'pending']);
    expect($company->fresh()->verified_at)->toBeNull();
});

it('tells the employer in the app when a request is approved or rejected, and that they can ask again', function () {
    [$e1] = evEmployer('Notify Approve Co');
    [$e2] = evEmployer('Notify Reject Co');
    Livewire::actingAs($e1)->test(CompanyProfile::class)->call('requestVerification');
    Livewire::actingAs($e2)->test(CompanyProfile::class)->call('requestVerification');
    $admin = makeUser('admin');

    $r1 = EmployerVerification::where('requested_by', $e1->id)->sole();
    $r2 = EmployerVerification::where('requested_by', $e2->id)->sole();
    Livewire::actingAs($admin)->test(Verifications::class)
        ->call('approve', $r1->id)
        ->set('note', 'We could not match the domain to the company.')
        ->call('reject', $r2->id);

    $a = $e1->notifications()->sole();
    expect($a->data['kind'])->toBe('verification_decided')->and($a->data['approved'])->toBeTrue();
    $b = $e2->notifications()->sole();
    expect($b->data['approved'])->toBeFalse()->and($b->data['note'])->toBe('We could not match the domain to the company.');

    $this->actingAs($e1)->get('/notifications')->assertOk()->assertSee('was approved');
    $this->actingAs($e2)->get('/notifications')->assertOk()->assertSee('was not approved')->assertSee('You can ask again')->assertSee('We could not match the domain');
    expect($admin->notifications()->count())->toBe(0);
});

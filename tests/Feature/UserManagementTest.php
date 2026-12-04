<?php

use App\Livewire\Admin\UserDetail;
use App\Livewire\Admin\Users;
use App\Livewire\Auth\Login;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Post;
use App\Models\User;
use Livewire\Livewire;

/** Phase UM1: a searchable user list with real counts, a detail page, and suspension that actually blocks. */

it('counts real accounts, not estimates', function () {
    $owner = makeUser('super_admin');
    makeUser('candidate');
    makeUser('candidate');
    makeUser('admin');
    $banned = makeUser('candidate');
    $banned->suspend($owner, 'Spam applications from this account.');

    $this->actingAs($owner)->get(route('admin.users'))
        ->assertOk()
        ->assertSeeHtml('data-testid="count-total">5<')
        ->assertSeeHtml('data-testid="count-candidates">3<')
        ->assertSeeHtml('data-testid="count-staff">2<')
        ->assertSeeHtml('data-testid="count-suspended">1<');
});

it('searches by name and by email, and filters by status', function () {
    $admin = makeUser('super_admin');
    makeUser('candidate', ['name' => 'Mariam Farouk', 'email' => 'mariam@example.test']);
    makeUser('candidate', ['name' => 'Tarek Ali', 'email' => 'tarek@example.test']);

    Livewire::actingAs($admin)->test(Users::class)
        ->set('search', 'Mariam')->assertSee('Mariam Farouk')->assertDontSee('Tarek Ali');

    Livewire::actingAs($admin)->test(Users::class)
        ->set('search', 'tarek@example')->assertSee('Tarek Ali')->assertDontSee('Mariam Farouk');

    Livewire::actingAs($admin)->test(Users::class)
        ->set('search', 'nobody-here')->assertSee('No accounts match this search.');
});

it('refuses a suspension without a reason and writes nothing', function () {
    $admin = makeUser('super_admin');
    $target = makeUser('candidate');

    Livewire::actingAs($admin)->test(Users::class)
        ->call('startSuspend', $target->id)
        ->set('reason', '')
        ->call('suspend')
        ->assertHasErrors('reason');

    expect($target->fresh()->status)->toBe('active')
        ->and(AuditLog::where('action', 'admin.user_suspended')->count())->toBe(0);
});

it('suspends with a reason, audits it, and blocks sign-in', function () {
    $admin = makeUser('super_admin');
    $target = makeUser('candidate', ['email' => 'banned@example.test']);
    $target->forceFill(['password' => 'Secret-pass-1'])->save();

    Livewire::actingAs($admin)->test(Users::class)
        ->call('startSuspend', $target->id)
        ->set('reason', 'Fraudulent employer applications.')
        ->call('suspend')
        ->assertHasNoErrors();

    $target->refresh();
    expect($target->status)->toBe('suspended')
        ->and($target->suspended_reason)->toBe('Fraudulent employer applications.')
        ->and($target->suspended_at)->not->toBeNull()
        ->and($target->suspended_by)->toBe($admin->id);

    $audit = AuditLog::where('action', 'admin.user_suspended')->where('subject_id', $target->id)->first();
    expect($audit)->not->toBeNull()
        ->and($audit->metadata['reason'])->toBe('Fraudulent employer applications.');

    // The sign-in form refuses, and says why.
    Livewire::test(Login::class)
        ->set('email', 'banned@example.test')
        ->set('password', 'Secret-pass-1')
        ->call('login')
        ->assertHasErrors('email');
    expect(auth()->id())->not->toBe($target->id);
});

it('logs out a suspended account on its next request', function () {
    $admin = makeUser('super_admin');
    $target = makeUser('candidate');

    $this->actingAs($target)->get(route('dashboard'))->assertOk();

    $target->suspend($admin, 'Chargeback abuse.');
    $this->actingAs($target->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();
});

it('shows a real detail page: roles, applications, posts and last login', function () {
    $admin = makeUser('super_admin');
    $target = makeUser('candidate', ['name' => 'Dina Saleh', 'email' => 'dina@example.test']);
    $target->forceFill(['last_login_at' => '2026-12-03 18:20:00'])->save();

    Application::create(['user_id' => $target->id, 'title' => 'Backend Engineer', 'company_name' => 'Nile Systems']);
    Application::create(['user_id' => $target->id, 'title' => 'Data Analyst', 'company_name' => 'Delta Labs']);
    Post::create(['user_id' => $target->id, 'body' => 'Looking for a Laravel role in Cairo.', 'visibility' => Post::PUBLIC]);

    $this->actingAs($admin)->get(route('admin.user', $target))->assertOk()
        ->assertSee('Dina Saleh')->assertSee('3 Dec 2026, 6:20 PM')->assertSeeHtml('data-testid="user-status-active"')
        ->assertDontSee('dina@example.test')->assertDontSee('Backend Engineer');   // personal data is behind a logged reason (StaffDataAccessTest)

    Livewire::actingAs($admin)->test(UserDetail::class, ['user' => $target])
        ->set('accessReason', 'Support ticket: candidate asked for help')->call('unlock')
        ->assertSee('dina@example.test')
        ->assertSee('Backend Engineer')
        ->assertSee('Delta Labs')
        ->assertSee('Looking for a Laravel role in Cairo.');
});

it('suspends from the detail page and reinstates with an audit row', function () {
    $admin = makeUser('super_admin');
    $target = makeUser('candidate');

    Livewire::actingAs($admin)->test(UserDetail::class, ['user' => $target])
        ->call('startSuspend')
        ->set('reason', 'Repeated harassment reports.')
        ->call('suspend')
        ->assertHasNoErrors()
        ->assertSeeHtml('data-testid="suspension-reason"');

    expect($target->fresh()->status)->toBe('suspended');

    Livewire::actingAs($admin)->test(UserDetail::class, ['user' => $target->fresh()])
        ->call('reinstate');

    $target->refresh();
    expect($target->status)->toBe('active')
        ->and($target->suspended_reason)->toBeNull()
        ->and($target->suspended_at)->toBeNull()
        ->and(AuditLog::where('action', 'admin.user_reinstated')->where('subject_id', $target->id)->exists())->toBeTrue();

    // The account is still there: suspending never deletes.
    expect(User::find($target->id))->not->toBeNull();
});

it('keeps a plain admin away from staff accounts and from self-suspension', function () {
    $admin = makeUser('admin');
    $superAdmin = makeUser('super_admin');
    $other = makeUser('candidate');

    // A plain admin cannot suspend a super admin.
    Livewire::actingAs($admin)->test(Users::class)
        ->call('startSuspend', $superAdmin->id)
        ->assertStatus(403);

    // And cannot suspend themselves.
    Livewire::actingAs($admin)->test(Users::class)
        ->call('startSuspend', $admin->id)
        ->assertStatus(403);

    expect($superAdmin->fresh()->status)->toBe('active')
        ->and($admin->fresh()->status)->toBe('active')
        ->and($other->fresh()->status)->toBe('active');
});

it('is staff only, on the list and on the detail page', function () {
    $candidate = makeUser('candidate');
    $other = makeUser('candidate');

    $this->actingAs($candidate)->get(route('admin.users'))->assertStatus(403);
    $this->actingAs($candidate)->get(route('admin.user', $other))->assertStatus(403);
});

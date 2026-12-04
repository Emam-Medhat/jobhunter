<?php

use App\Livewire\Admin\UserDetail;
use App\Livewire\Admin\Users;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\CandidateProfile;
use App\Models\Post;
use App\Services\Admin\StaffDataAccess;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/** Staff see a candidate's personal data only with a written reason, one account at a time, and every view writes an audit row. */

function sda_target(): \App\Models\User
{
    $t = makeUser('candidate', ['name' => 'Dina Saleh', 'email' => 'dina.saleh@example.test']);
    CandidateProfile::updateOrCreate(['user_id' => $t->id], ['headline' => 'Quality engineer in Cairo']);
    Post::create(['user_id' => $t->id, 'body' => 'My private thoughts on hiring']);

    return $t->fresh();
}

it('hides email, profile, applications and posts until a reason is given', function () {
    $staff = makeUser('admin'); $t = sda_target();
    $this->actingAs($staff)->get(route('admin.user', $t))->assertOk()
        ->assertSee('Dina Saleh')
        ->assertDontSee('dina.saleh@example.test')->assertDontSee('Quality engineer in Cairo')->assertDontSee('My private thoughts on hiring');
});

it('needs a real reason, and a refused unlock writes nothing and shows nothing', function () {
    $staff = makeUser('admin'); $t = sda_target();
    $before = AuditLog::count();
    $c = Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t]);
    $c->set('accessReason', '')->call('unlock')->assertHasErrors('accessReason');
    $c->set('accessReason', 'short')->call('unlock')->assertHasErrors('accessReason');
    $c->assertDontSee('dina.saleh@example.test');
    expect(AuditLog::count())->toBe($before);
});

it('an unlock writes who, what and why, and then shows the data', function () {
    $staff = makeUser('admin'); $t = sda_target();
    Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])
        ->set('accessReason', 'Candidate wrote in: cannot upload CV, ticket 4411')->call('unlock')->assertHasNoErrors()
        ->assertSee('dina.saleh@example.test')->assertSee('Quality engineer in Cairo')->assertSee('My private thoughts on hiring');
    $row = AuditLog::where('action', 'admin.user_data_viewed')->latest('id')->first();
    expect($row->actor_id)->toBe($staff->id)->and($row->subject_type)->toBe('User')->and($row->subject_id)->toBe($t->id)
        ->and($row->metadata['reason'])->toBe('Candidate wrote in: cannot upload CV, ticket 4411')
        ->and($row->metadata['sections'])->toBe(['contact', 'profile', 'applications', 'posts'])
        ->and($row->ip_address)->not->toBeNull();
    // the audit page shows the reason to staff who can read it
    $owner = makeUser('super_admin');
    $this->actingAs($owner)->get(route('admin.audit'))->assertOk()->assertSee('ticket 4411');
});

it('hiding and looking again needs a new reason and writes a new row', function () {
    $staff = makeUser('admin'); $t = sda_target();
    $c = Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->set('accessReason', 'First look: support ticket 1')->call('unlock')->call('lock')->assertDontSee('dina.saleh@example.test');
    $c->call('unlock')->assertHasErrors('accessReason');
    expect(AuditLog::where('action', 'admin.user_data_viewed')->count())->toBe(1);
    $c->set('accessReason', 'Second look: support ticket 1')->call('unlock')->assertSee('dina.saleh@example.test');
    expect(AuditLog::where('action', 'admin.user_data_viewed')->count())->toBe(2);
});

it('the browser cannot flip the unlocked flag itself', function () {
    $staff = makeUser('admin'); $t = sda_target();
    expect(fn () => Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->set('unlocked', true))->toThrow(\Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException::class);
});

it('candidates cannot open the page or the unlock, and a different account is a different view', function () {
    $cand = makeUser('candidate'); $t = sda_target();
    $this->actingAs($cand)->get(route('admin.user', $t))->assertForbidden();
    Livewire::actingAs($cand)->test(UserDetail::class, ['user' => $t])->assertForbidden();
    $staff = makeUser('admin'); $other = makeUser('candidate', ['email' => 'other.person@example.test']);
    Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->set('accessReason', 'Support ticket for Dina')->call('unlock');
    // opening another person starts locked again
    $this->actingAs($staff)->get(route('admin.user', $other))->assertOk()->assertDontSee('other.person@example.test');
});

it('is rate limited per staff member, so accounts cannot be walked through', function () {
    $staff = makeUser('admin'); $t = sda_target();
    RateLimiter::clear('staff-data:'.$staff->id);
    for ($i = 0; $i < StaffDataAccess::MAX_PER_HOUR; $i++) { StaffDataAccess::unlock($staff, $t, "Support ticket number $i"); }
    Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->set('accessReason', 'One more look please, ticket 99')->call('unlock')->assertHasErrors('accessReason')->assertDontSee('dina.saleh@example.test');
    expect(AuditLog::where('action', 'admin.user_data_viewed')->count())->toBe(StaffDataAccess::MAX_PER_HOUR);
});

it('the user list shows masked emails only, and still finds a person by the email they give', function () {
    $staff = makeUser('admin'); sda_target();
    $html = Livewire::actingAs($staff)->test(Users::class)->assertSee('d*****@example.test')->assertDontSee('dina.saleh@example.test')->html();
    expect($html)->not->toContain('dina.saleh@example.test');
    Livewire::actingAs($staff)->test(Users::class)->set('search', 'dina.saleh@example.test')->assertSee('Dina Saleh')->assertDontSee('dina.saleh@example.test');
    expect(StaffDataAccess::maskEmail('ab@x.test'))->toBe('a*@x.test')->and(StaffDataAccess::maskEmail(null))->toBe('—');
});

it('every new admin string has an Arabic translation', function () {
    $ar = json_decode(file_get_contents(base_path('lang/ar.json')), true);
    foreach (["Personal data", "Show personal data", "Hide personal data", "Personal data viewed", "Why do you need to see this person's data?", "The reason needs at least 10 characters.", "Too many data views this hour. Try again later."] as $k) { expect($ar)->toHaveKey($k); }
});

it('keeps dates and the place isolated left-to-right inside Arabic sentences on the admin user page', function () {
    $staff = makeUser('admin'); $t = sda_target();
    $t->forceFill(['last_login_at' => '2026-12-03 18:20:00'])->save();
    $staff->forceFill(['locale' => 'ar'])->save();
    $html = $this->actingAs($staff)->get(route('admin.user', $t))->assertOk()->getContent();
    app()->setLocale('ar');
    expect($html)->toContain('<bdi dir="ltr">'.\App\Support\Dates::format(\Illuminate\Support\Carbon::parse('2026-12-03 18:20:00', 'UTC')).'</bdi>')->toContain('<bdi dir="ltr">'.$t->created_at->format('Y-m-d').'</bdi>');
});

it('tells the candidate which sections were opened and why, never who opened them', function () {
    $staff = makeUser('admin', ['name' => 'Karim Staffer', 'email' => 'karim.staffer@example.test']); $t = sda_target();
    Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->set('accessReason', 'Candidate wrote in: cannot upload CV')->call('unlock')->assertHasNoErrors();
    $n = $t->notifications()->latest()->first();
    expect($n->data['kind'])->toBe('staff_data_viewed')->and($n->data['sections'])->toBe(['contact', 'profile', 'applications', 'posts'])
        ->and($n->data['reason'])->toBe('Candidate wrote in: cannot upload CV');
    expect(json_encode($n->data))->not->toContain('Karim')->not->toContain('staffer')->not->toContain((string) $staff->id.'"');
    // next login: the unread count shows and the list names sections and reason
    $this->actingAs($t)->get(route('notifications'))->assertOk()->assertSee('Our staff looked at your account data')
        ->assertSee('Contact details, Profile, Applications, Posts')->assertSee('Candidate wrote in: cannot upload CV')->assertDontSee('Karim');
    expect($t->fresh()->visibleUnreadCount())->toBe(1);
    // the email renders in English and Arabic without the staff identity
    $mail = (new \App\Notifications\StaffViewedYourData($n->data['sections'], $n->data['reason']))->toMail($t);
    $text = implode(' ', array_merge([$mail->subject], $mail->introLines));
    expect($text)->toContain('Sections viewed')->toContain('Candidate wrote in')->not->toContain('Karim');
    app()->setLocale('ar');
    $ar = (new \App\Notifications\StaffViewedYourData($n->data['sections'], $n->data['reason']))->toMail($t);
    expect($ar->subject)->toBe('اطّلع فريقنا على بيانات حسابك')->and(implode(' ', $ar->introLines))->toContain('بيانات التواصل');
});

it('always writes the in-app notice, and only the email follows the email toggle', function () {
    $t = sda_target();
    $n = new \App\Notifications\StaffViewedYourData(['contact'], 'A reason that is long enough');
    expect($n->via($t))->toBe(['database', 'mail']);
    \App\Models\NotificationPreference::for($t)->forceFill(['channel_email' => false])->save();
    expect($n->via($t->fresh()))->toBe(['database']);
    // in-app switched off and email switched off: the notice is still written and visible, no mail is sent
    \App\Models\NotificationPreference::for($t)->forceFill(['channel_email' => false, 'channel_database' => false])->save();
    expect($n->via($t->fresh()))->toBe(['database']);
    $staff = makeUser('admin');
    \Illuminate\Support\Facades\Mail::fake();
    Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t->fresh()])->set('accessReason', 'Both channels are switched off')->call('unlock')->assertHasNoErrors();
    expect($t->notifications()->count())->toBe(1)->and($t->notifications()->first()->data['kind'])->toBe('staff_data_viewed');
    $this->actingAs($t->fresh())->get(route('notifications'))->assertOk()->assertSee('Our staff looked at your account data');
    // email on: the mail channel is used
    \App\Models\NotificationPreference::for($t)->forceFill(['channel_email' => true])->save();
    expect($n->via($t->fresh()))->toBe(['database', 'mail']);
});

it('keeps the reason required, takes an optional ticket reference, stores it in the audit row and shows it in the staff-actions list', function () {
    $staff = makeUser('admin'); $t = sda_target();
    // the reason stays required, a ticket alone is not enough
    Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->set('accessTicket', 'SUP-4411')->call('unlock')->assertHasErrors(['accessReason']);
    expect(AuditLog::where('action', 'admin.user_data_viewed')->count())->toBe(0);
    // an unlock without a ticket still works and stores none
    Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->set('accessReason', 'Support request, no ticket yet')->call('unlock')->assertHasNoErrors();
    expect(AuditLog::where('action', 'admin.user_data_viewed')->latest('id')->first()->metadata)->not->toHaveKey('ticket');
    // with a ticket
    $c = Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->set('accessReason', 'Candidate wrote in about a CV upload')->set('accessTicket', ' SUP-4411 ')->call('unlock')->assertHasNoErrors();
    expect(AuditLog::where('action', 'admin.user_data_viewed')->latest('id')->first()->metadata['ticket'])->toBe('SUP-4411');
    Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->assertSee('SUP-4411');
    $this->actingAs(makeUser('super_admin'))->get(route('admin.audit'))->assertOk()->assertSee('SUP-4411');
    // junk is refused and writes nothing
    $before = AuditLog::where('action', 'admin.user_data_viewed')->count();
    Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->set('accessReason', 'Another valid reason here')->set('accessTicket', '<script>alert(1)</script>')->call('unlock')->assertHasErrors(['accessTicket']);
    Livewire::actingAs($staff)->test(UserDetail::class, ['user' => $t])->set('accessReason', 'Another valid reason here')->set('accessTicket', str_repeat('A', 61))->call('unlock')->assertHasErrors(['accessTicket']);
    expect(AuditLog::where('action', 'admin.user_data_viewed')->count())->toBe($before);
});

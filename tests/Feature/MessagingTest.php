<?php

use App\Livewire\Candidate\CompanyDetail;
use App\Livewire\Messaging\Inbox;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Messaging\Messaging;
use Livewire\Livewire;

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toBe('jobhunter_test');
});

function msgCompany(string $name = 'Messaging Fixture Co'): array
{
    $employer = makeUser('candidate', ['name' => 'Employer Fixture']);
    $company = Company::create(['name' => $name, 'normalized_name' => mb_strtolower($name), 'owner_user_id' => $employer->id]);

    return [$employer->fresh(), $company];
}

it('starts a thread from the company page and reuses it on a second click', function () {
    [$employer, $company] = msgCompany();
    $candidate = makeUser('candidate', ['name' => 'Candidate Fixture']);

    Livewire::actingAs($candidate)->test(CompanyDetail::class, ['company' => $company])
        ->call('messageEmployer')
        ->assertRedirect();

    $c = Conversation::where('candidate_id', $candidate->id)->where('employer_id', $employer->id)->firstOrFail();
    expect((int) $c->company_id)->toBe((int) $company->id);

    Livewire::actingAs($candidate)->test(CompanyDetail::class, ['company' => $company])->call('messageEmployer');
    expect(Conversation::count())->toBe(1);
});

it('says so when the company has no employer account to message', function () {
    $company = Company::create(['name' => 'Ownerless Fixture Co', 'normalized_name' => 'ownerless fixture co']);
    $candidate = makeUser('candidate');

    Livewire::actingAs($candidate)->test(CompanyDetail::class, ['company' => $company])
        ->call('messageEmployer')
        ->assertSet('message', 'This company has no employer account on the site yet, so there is nobody to message.');

    expect(Conversation::count())->toBe(0);
});

it('delivers a message to the other party and marks it read when they open the thread', function () {
    [$employer, $company] = msgCompany();
    $candidate = makeUser('candidate', ['name' => 'Writer Fixture']);
    $c = Messaging::start($candidate, $employer, $company->id);

    Livewire::actingAs($candidate)->test(Inbox::class, ['conversation' => $c->id])
        ->set('body', 'Hello, I applied for the backend role.')
        ->call('send')
        ->assertSet('message', 'Sent.')
        ->assertSee('Hello, I applied for the backend role.');

    expect(Message::where('conversation_id', $c->id)->count())->toBe(1);
    expect(Messaging::unreadCount($employer->fresh()))->toBe(1);

    Livewire::actingAs($employer->fresh())->test(Inbox::class, ['conversation' => $c->id])
        ->assertSee('Hello, I applied for the backend role.');

    expect(Messaging::unreadCount($employer->fresh()))->toBe(0);
    expect(Message::first()->read_at)->not->toBeNull();
});

it('lets the employer reply and the candidate see the reply', function () {
    [$employer, $company] = msgCompany();
    $candidate = makeUser('candidate');
    $c = Messaging::start($candidate, $employer, $company->id);
    Messaging::send($c, $candidate, 'Question about the role.');

    Livewire::actingAs($employer)->test(Inbox::class, ['conversation' => $c->id])
        ->set('body', 'Thanks for reaching out - interview slots go out Friday.')
        ->call('send');

    Livewire::actingAs($candidate)->test(Inbox::class, ['conversation' => $c->id])
        ->assertSee('interview slots go out Friday');
});

it('keeps a stranger out of a thread they are not part of', function () {
    [$employer, $company] = msgCompany();
    $candidate = makeUser('candidate');
    $stranger = makeUser('candidate');
    $c = Messaging::start($candidate, $employer, $company->id);

    Livewire::actingAs($stranger)->test(Inbox::class)->assertDontSee('Messaging Fixture Co');
    Livewire::actingAs($stranger)->test(Inbox::class, ['conversation' => $c->id])->assertStatus(404);

    $threw = false;
    try {
        Messaging::send($c, $stranger, 'let me in');
    } catch (\Illuminate\Validation\ValidationException $e) {
        $threw = true;
    }
    expect($threw)->toBeTrue();
    expect(Message::count())->toBe(0);
});

it('refuses an empty message and a message over the cap', function () {
    [$employer, $company] = msgCompany();
    $candidate = makeUser('candidate');
    $c = Messaging::start($candidate, $employer, $company->id);

    Livewire::actingAs($candidate)->test(Inbox::class, ['conversation' => $c->id])
        ->set('body', '   ')
        ->call('send')
        ->assertHasErrors(['body' => 'required']);

    Livewire::actingAs($candidate)->test(Inbox::class, ['conversation' => $c->id])
        ->set('body', str_repeat('a', Messaging::MAX_BODY + 1))
        ->call('send')
        ->assertHasErrors(['body' => 'max']);

    expect(Message::count())->toBe(0);
});

it('shows an honest empty inbox when there are no threads', function () {
    $user = makeUser('candidate');
    Livewire::actingAs($user)->test(Inbox::class)->assertSee('No conversations yet.');
});

it('escapes message bodies', function () {
    [$employer, $company] = msgCompany();
    $candidate = makeUser('candidate');
    $c = Messaging::start($candidate, $employer, $company->id);

    Livewire::actingAs($candidate)->test(Inbox::class, ['conversation' => $c->id])
        ->set('body', '<script>window.__xss=1</script>')
        ->call('send')
        ->assertDontSee('<script>window.__xss=1</script>', false);
});

it('shows an unread message badge in the navigation and clears it when the thread is opened', function () {
    $candidate = makeUser('candidate');
    $employer = makeUser('candidate', ['name' => 'Employer Fixture']);
    $company = \App\Models\Company::create(['name' => 'Badge Co', 'normalized_name' => 'badge co', 'owner_user_id' => $employer->id]);
    $conv = \App\Services\Messaging\Messaging::start($candidate, $employer, $company->id);
    \App\Services\Messaging\Messaging::send($conv, $employer, 'Hello from the employer');

    $this->actingAs($candidate)->get('/dashboard')->assertOk()
        ->assertSee('data-testid="nav-messages-badge"', false)
        ->assertSee('nav-messages-badge">1<', false);

    $this->actingAs($candidate)->get('/messages?c='.$conv->id)->assertOk();

    $this->actingAs($candidate)->get('/dashboard')->assertOk()
        ->assertDontSee('data-testid="nav-messages-badge"', false);
});

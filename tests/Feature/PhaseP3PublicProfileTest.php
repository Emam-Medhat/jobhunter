<?php

use App\Livewire\Candidate\ProfileForm;
use App\Models\CandidateProfile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

function p3profile(User $user, array $over = []): CandidateProfile
{
    $p = $user->candidateProfile;
    $p->update(array_merge([
        'full_name' => $user->name,
        'current_city' => 'Mansoura',
        'current_country' => 'Egypt',
        'headline' => 'Backend developer',
        'phone' => '+201000000123',
        'email' => 'private-'.$user->id.'@example.test',
        'expected_salary' => 9000,
        'work_authorization' => 'Egyptian citizen',
        'requires_visa_sponsorship' => true,
    ], $over));

    return $p->fresh();
}

it('is private by default and has no public page', function () {
    $user = makeUser();
    p3profile($user);

    expect($user->fresh()->profile_public)->toBeFalse()
        ->and($user->fresh()->profile_slug)->toBeNull();

    $this->get('/p/'.($user->profile_slug ?? 'nobody'))->assertNotFound();
});

it('publishes the profile only after the owner turns visibility on', function () {
    Storage::fake('public');
    $user = makeUser();
    $p = p3profile($user);
    $p->experiences()->create(['title' => 'Developer', 'company' => 'Nile Robotics', 'start_date' => '2021-03-01', 'is_current' => true]);
    $p->educations()->create(['institution' => 'Mansoura University', 'degree' => 'BSc', 'end_year' => 2024]);

    Livewire::actingAs($user)->test(ProfileForm::class)
        ->set('about', 'I build Laravel backends.')
        ->set('public_profile', true)
        ->call('save')->assertHasNoErrors()->assertSet('saved', true);

    $user = $user->fresh();
    expect($user->profile_public)->toBeTrue()
        ->and($user->profile_slug)->toBe(\Illuminate\Support\Str::slug($user->name))
        ->and($user->profile_about)->toBe('I build Laravel backends.');

    $res = $this->get('/p/'.$user->profile_slug)->assertOk();
    $res->assertSee('Backend developer')
        ->assertSee('Nile Robotics')
        ->assertSee('Mansoura University')
        ->assertSee('I build Laravel backends.')
        ->assertSee('Egypt');

    // Nothing private leaks onto the public page.
    $html = $res->getContent();
    expect($html)->not->toContain('private-'.$user->id.'@example.test')
        ->and($html)->not->toContain('+201000000123')
        ->and($html)->not->toContain('9000')
        ->and($html)->not->toContain('Egyptian citizen');
});

it('goes dark again when the owner turns visibility off', function () {
    Storage::fake('public');
    $user = makeUser();
    p3profile($user);

    Livewire::actingAs($user)->test(ProfileForm::class)->set('public_profile', true)->call('save')->assertHasNoErrors();
    $slug = $user->fresh()->profile_slug;
    $this->get('/p/'.$slug)->assertOk();

    Livewire::actingAs($user->fresh())->test(ProfileForm::class)->set('public_profile', false)->call('save')->assertHasNoErrors();
    $this->get('/p/'.$slug)->assertNotFound();
});

it('keeps slugs unique and honours a chosen one', function () {
    Storage::fake('public');
    $a = makeUser('candidate', ['name' => 'Sara Ali']);
    $b = makeUser('candidate', ['name' => 'Sara Ali']);

    Livewire::actingAs($a)->test(ProfileForm::class)->set('public_profile', true)->call('save')->assertHasNoErrors();
    Livewire::actingAs($b)->test(ProfileForm::class)->set('public_profile', true)->call('save')->assertHasNoErrors();

    expect($a->fresh()->profile_slug)->toBe('sara-ali')
        ->and($b->fresh()->profile_slug)->toBe('sara-ali-2');

    // A third user cannot claim a slug that is taken.
    $c = makeUser('candidate', ['name' => 'Omar Nabil']);
    Livewire::actingAs($c)->test(ProfileForm::class)->set('slug', 'sara-ali')->set('public_profile', true)
        ->call('save')->assertHasErrors(['slug']);
    expect($c->fresh()->profile_slug)->toBeNull();

    // The owner can keep their own slug without tripping the unique rule.
    Livewire::actingAs($a->fresh())->test(ProfileForm::class)->set('slug', 'sara-ali')->set('public_profile', true)
        ->call('save')->assertHasNoErrors();
});

it('rejects slugs that are not url safe', function () {
    $user = makeUser();

    foreach (['Has Spaces', 'UPPER', 'bad_underscore', '-leading', 'a'] as $bad) {
        Livewire::actingAs($user)->test(ProfileForm::class)->set('slug', $bad)->call('save')->assertHasErrors(['slug']);
    }
});

it('escapes anything a visitor could inject', function () {
    Storage::fake('public');
    $user = makeUser('candidate', ['name' => '<script>alert(1)</script>Hacker']);
    $p = p3profile($user, ['headline' => '<img src=x onerror=alert(2)>', 'current_city' => '"><script>alert(3)</script>']);

    Livewire::actingAs($user)->test(ProfileForm::class)
        ->set('about', '<script>alert(4)</script>about text')
        ->set('public_profile', true)->call('save')->assertHasNoErrors();

    $html = $this->get('/p/'.$user->fresh()->profile_slug)->assertOk()->getContent();

    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->not->toContain('<img src=x onerror=alert(2)>')
        ->and($html)->not->toContain('<script>alert(3)</script>')
        ->and($html)->not->toContain('<script>alert(4)</script>')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('never renders a javascript or data url as a link', function () {
    Storage::fake('public');
    $user = makeUser();
    $p = $user->candidateProfile;
    // Written straight to the table: the editor validates URLs, an older or imported row might not.
    $p->update(['portfolio_url' => 'javascript:alert(1)', 'github_url' => 'data:text/html,<script>alert(1)</script>', 'linkedin_url' => 'https://linkedin.com/in/example']);
    $p->projects()->create(['name' => 'Sneaky', 'url' => 'javascript:alert(9)']);

    // Published without going through the editor: the render-time guard must hold on its own.
    $user->forceFill(['profile_public' => true, 'profile_slug' => 'sneaky-links'])->save();

    $html = $this->get('/p/sneaky-links')->assertOk()->getContent();
    expect($html)->not->toContain('javascript:alert')
        ->and($html)->not->toContain('data:text/html')
        ->and($html)->toContain('https://linkedin.com/in/example');
});

it('saves projects in order and shows them publicly', function () {
    Storage::fake('public');
    $user = makeUser();
    p3profile($user);

    Livewire::actingAs($user)->test(ProfileForm::class)
        ->call('addProject')->set('projects.0.name', 'Job Hunter')->set('projects.0.url', 'https://example.test/jobhunter')->set('projects.0.description', 'A job board.')
        ->call('addProject')->set('projects.1.name', 'Second project')
        ->set('public_profile', true)
        ->call('save')->assertHasNoErrors();

    $projects = $user->candidateProfile->projects()->get();
    expect($projects)->toHaveCount(2)
        ->and($projects->pluck('name')->all())->toBe(['Job Hunter', 'Second project'])
        ->and($projects->pluck('position')->all())->toBe([0, 1]);

    $this->get('/p/'.$user->fresh()->profile_slug)->assertOk()
        ->assertSee('Job Hunter')->assertSee('Second project')->assertSee('A job board.');
});

it('does not let one user edit another user profile', function () {
    Storage::fake('public');
    $a = makeUser('candidate', ['name' => 'Owner One']);
    $b = makeUser('candidate', ['name' => 'Owner Two']);
    p3profile($a);
    p3profile($b);
    $a->candidateProfile->projects()->create(['name' => 'A project']);

    Livewire::actingAs($b)->test(ProfileForm::class)
        ->set('public_profile', true)
        ->set('projects', [])
        ->call('save')->assertHasNoErrors();

    // B's save only touched B.
    expect($a->candidateProfile->projects()->count())->toBe(1)
        ->and($a->fresh()->profile_public)->toBeFalse()
        ->and($a->fresh()->profile_slug)->toBeNull()
        ->and($b->fresh()->profile_public)->toBeTrue();
});

it('stores an avatar and a cover on the public disk and can remove them', function () {
    Storage::fake('public');
    $user = makeUser();

    Livewire::actingAs($user)->test(ProfileForm::class)
        ->set('avatar', UploadedFile::fake()->image('me.png', 400, 400))
        ->set('cover', UploadedFile::fake()->image('cover.png', 1200, 300))
        ->call('save')->assertHasNoErrors();

    $user = $user->fresh();
    expect($user->avatar_path)->not->toBeNull()->and($user->cover_path)->not->toBeNull();
    Storage::disk('public')->assertExists($user->avatar_path);
    Storage::disk('public')->assertExists($user->cover_path);

    Livewire::actingAs($user)->test(ProfileForm::class)->call('removeImage', 'avatar')->assertHasNoErrors();
    expect($user->fresh()->avatar_path)->toBeNull();
    Storage::disk('public')->assertMissing($user->avatar_path);

    // Replacing a cover deletes the old file instead of leaving orphans.
    $old = $user->fresh()->cover_path;
    Livewire::actingAs($user->fresh())->test(ProfileForm::class)
        ->set('cover', UploadedFile::fake()->image('new.png', 900, 250))
        ->call('save')->assertHasNoErrors();
    Storage::disk('public')->assertMissing($old);
    Storage::disk('public')->assertExists($user->fresh()->cover_path);
});

it('rejects a non image or oversized upload', function () {
    Storage::fake('public');
    $user = makeUser();

    Livewire::actingAs($user)->test(ProfileForm::class)
        ->set('avatar', UploadedFile::fake()->create('resume.pdf', 100, 'application/pdf'))
        ->call('save')->assertHasErrors(['avatar']);

    Livewire::actingAs($user)->test(ProfileForm::class)
        ->set('avatar', UploadedFile::fake()->image('huge.png')->size(3000))
        ->call('save')->assertHasErrors(['avatar']);

    expect($user->fresh()->avatar_path)->toBeNull();
});

it('shows the owner a preview notice and visitors do not get it', function () {
    Storage::fake('public');
    $user = makeUser();
    p3profile($user);
    Livewire::actingAs($user)->test(ProfileForm::class)->set('public_profile', true)->call('save')->assertHasNoErrors();
    $slug = $user->fresh()->profile_slug;

    $this->actingAs($user->fresh())->get('/p/'.$slug)->assertOk()->assertSee('how your public profile looks');

    auth()->logout();
    $this->get('/p/'.$slug)->assertOk()->assertDontSee('how your public profile looks');
});

it('does not index the public page and marks it noindex', function () {
    Storage::fake('public');
    $user = makeUser();
    p3profile($user);
    Livewire::actingAs($user)->test(ProfileForm::class)->set('public_profile', true)->call('save')->assertHasNoErrors();

    $this->get('/p/'.$user->fresh()->profile_slug)->assertOk()
        ->assertSee('name="robots" content="noindex, nofollow"', false);
});

it('hides empty sections instead of rendering empty headings', function () {
    Storage::fake('public');
    $user = makeUser();
    $user->candidateProfile->update(['headline' => 'Only a headline']);

    Livewire::actingAs($user)->test(ProfileForm::class)->set('public_profile', true)->call('save')->assertHasNoErrors();

    $res = $this->get('/p/'.$user->fresh()->profile_slug)->assertOk();
    $res->assertSee('Only a headline')->assertDontSee('Experience')->assertDontSee('Certifications');
});

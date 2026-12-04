<?php

use App\Livewire\Candidate\CompanyDetail;
use App\Livewire\Employer\CompanyProfile;
use App\Livewire\Social\Feed;
use App\Models\Company;
use App\Models\Post;
use App\Services\Employer\EmployerAccess;
use Livewire\Livewire;

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toBe('jobhunter_test');
});

function companyWithOwner(string $name = 'Posting Fixture Co'): array
{
    $owner = makeUser('candidate', ['name' => 'Owner Fixture']);
    $company = Company::create(['name' => $name, 'normalized_name' => mb_strtolower($name), 'owner_user_id' => $owner->id]);

    return [$owner->fresh(), $company];
}

it('lets the owner publish a post that then shows on the company page', function () {
    [$owner, $company] = companyWithOwner();

    Livewire::actingAs($owner)->test(CompanyProfile::class)
        ->set('post_body', 'We are hiring across the Gulf this quarter.')
        ->call('publishPost')
        ->assertSet('postMessage', 'Published. It is on your company page now.');

    $post = Post::where('company_id', $company->id)->firstOrFail();
    expect($post->body)->toBe('We are hiring across the Gulf this quarter.');
    expect($post->visibility)->toBe(Post::PUBLIC);

    $viewer = makeUser('candidate');
    Livewire::actingAs($viewer)->test(CompanyDetail::class, ['company' => $company])
        ->call('setTab', 'posts')
        ->assertSee('We are hiring across the Gulf this quarter.')
        ->assertSee('Posts from Posting Fixture Co');
});

it('shows an honest empty state before the company has posted', function () {
    [$owner, $company] = companyWithOwner('Empty Fixture Co');
    $viewer = makeUser('candidate');

    Livewire::actingAs($viewer)->test(CompanyDetail::class, ['company' => $company])
        ->call('setTab', 'posts')
        ->assertSee('This company has not posted anything yet.');
});

it('keeps company posts out of the personal feed', function () {
    [$owner, $company] = companyWithOwner();
    Post::create(['user_id' => $owner->id, 'company_id' => $company->id, 'body' => 'Company only post', 'visibility' => Post::PUBLIC]);

    $viewer = makeUser('candidate');
    Livewire::actingAs($viewer)->test(Feed::class)->assertDontSee('Company only post');
});

it('refuses a post from someone who does not manage the company', function () {
    [, $company] = companyWithOwner('Guarded Fixture Co');
    $stranger = makeUser('candidate');

    expect(EmployerAccess::canManage($stranger, $company))->toBeFalse();
    Livewire::actingAs($stranger)->test(CompanyProfile::class)->assertStatus(403);
    expect(Post::where('company_id', $company->id)->count())->toBe(0);
});

it('requires a body and caps it at 3000 characters', function () {
    [$owner, $company] = companyWithOwner();

    Livewire::actingAs($owner)->test(CompanyProfile::class)
        ->set('post_body', '')
        ->call('publishPost')
        ->assertHasErrors(['post_body' => 'required']);

    Livewire::actingAs($owner)->test(CompanyProfile::class)
        ->set('post_body', str_repeat('a', 3001))
        ->call('publishPost')
        ->assertHasErrors(['post_body' => 'max']);

    expect(Post::where('company_id', $company->id)->count())->toBe(0);
});

it('lets the owner delete a company post and refuses another company\'s post', function () {
    [$owner, $company] = companyWithOwner('Deleting Fixture Co');
    [$otherOwner, $otherCompany] = companyWithOwner('Other Fixture Co');
    $mine = Post::create(['user_id' => $owner->id, 'company_id' => $company->id, 'body' => 'Mine', 'visibility' => Post::PUBLIC]);
    $theirs = Post::create(['user_id' => $otherOwner->id, 'company_id' => $otherCompany->id, 'body' => 'Theirs', 'visibility' => Post::PUBLIC]);

    Livewire::actingAs($owner)->test(CompanyProfile::class)->call('deletePost', $mine->id);
    expect(Post::find($mine->id))->toBeNull();
    expect(Post::find($theirs->id))->not->toBeNull();

    // the other company's post is not reachable from this employer area; Livewire turns the
    // ModelNotFound into a 404, so the outcome to assert is that the row is still there
    Livewire::actingAs($owner)->test(CompanyProfile::class)->call('deletePost', $theirs->id);
    expect(Post::find($theirs->id))->not->toBeNull();
});

it('counts only this company\'s posts on its own page', function () {
    [$owner, $company] = companyWithOwner('Counting Fixture Co');
    [, $otherCompany] = companyWithOwner('Counting Other Co');
    Post::create(['user_id' => $owner->id, 'company_id' => $company->id, 'body' => 'First', 'visibility' => Post::PUBLIC]);
    Post::create(['user_id' => $owner->id, 'company_id' => $company->id, 'body' => 'Second', 'visibility' => Post::PUBLIC]);
    Post::create(['user_id' => $owner->id, 'company_id' => $otherCompany->id, 'body' => 'Not mine', 'visibility' => Post::PUBLIC]);

    Livewire::actingAs($owner)->test(CompanyDetail::class, ['company' => $company])
        ->call('setTab', 'posts')
        ->assertSee('First')
        ->assertSee('Second')
        ->assertDontSee('Not mine');
});

it('names an upload error "attachment", not the raw field, and drops the old Published line', function () {
    [$owner] = companyWithOwner();

    $c = Livewire::actingAs($owner)->test(CompanyProfile::class)
        ->set('post_body', 'First post.')
        ->call('publishPost')
        ->assertSet('postMessage', 'Published. It is on your company page now.')
        ->set('post_media', [\Illuminate\Http\UploadedFile::fake()->create('big.png', 30000, 'image/png')])
        ->assertHasErrors('post_media.0')
        ->assertSet('postMessage', null);

    $msgs = collect($c->errors()->all())->implode(' ');
    expect($msgs)->not->toContain('post_media')->and($msgs)->toContain('attachment');
});

it('drops duplicate specialties case-insensitively and keeps the first casing', function () {
    [$owner, $company] = companyWithOwner();

    $c = Livewire::actingAs($owner)->test(CompanyProfile::class)
        ->set('specialties_text', 'Hiring, Analytics, hiring, ANALYTICS , Cloud,')
        ->call('save');

    expect($company->fresh()->specialties)->toBe(['Hiring', 'Analytics', 'Cloud']);
    $c->assertSet('specialties_text', 'Hiring, Analytics, Cloud');
});

it('names the real server upload limit when PHP is what refused the file, and lets Livewire accept the largest app limit', function () {
    $msg = trans('validation.uploaded', ['attribute' => 'attachment']);
    expect($msg)->toContain('upload_max_filesize')->toContain(ini_get('upload_max_filesize'))->toContain('post_max_size');

    expect(config('livewire.temporary_file_upload.rules'))->toContain('max:25600');
    [$owner] = companyWithOwner();
    Livewire::actingAs($owner)->test(CompanyProfile::class)
        ->set('post_media', [\Illuminate\Http\UploadedFile::fake()->create('clip.mp4', 20000, 'video/mp4')])
        ->assertHasNoErrors('post_media.0');
});

<?php

use App\Livewire\Candidate\CompanyDetail;
use App\Livewire\Employer\CompanyProfile;
use App\Livewire\Social\Feed;
use App\Models\Company;
use App\Models\Plan;
use App\Models\Post;
use App\Models\PostMedia;
use App\Services\Billing\Billing;
use App\Services\Media\PostMediaStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/** A minimal but real MP4 header, so the MIME check reads the bytes rather than the file name. */
function fakeMp4(string $name = 'clip.mp4', int $kb = 64): UploadedFile
{
    $header = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41";
    $body = $header.str_repeat("\x00", max(0, $kb * 1024 - strlen($header)));

    return UploadedFile::fake()->createWithContent($name, $body);
}

beforeEach(function () {
    Storage::fake('public');
    Plan::updateOrCreate(['code' => 'free'], ['name' => 'Free', 'features' => ['ats_ai'], 'monthly_ai_credits' => 0, 'max_cvs' => 3, 'storage_mb' => 100, 'currency' => 'USD', 'price_cents' => null]);
});

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toBe('jobhunter_test');
});

it('stores an image with a post and renders it in the feed', function () {
    $user = makeUser('candidate');

    Livewire::actingAs($user)->test(Feed::class)
        ->set('body', 'A post with a picture')
        ->set('media', [UploadedFile::fake()->image('shot.png', 60, 40)])
        ->call('post')
        ->assertSet('message', 'Posted with 1 attachment.')
        ->assertSeeHtml('data-testid="post-image"');

    $media = PostMedia::firstOrFail();
    expect($media->kind)->toBe('image');
    expect($media->mime)->toBe('image/png');
    Storage::disk('public')->assertExists($media->path);
    expect($media->path)->toStartWith('posts/'.$user->id.'/');
});

it('accepts one video and renders a player', function () {
    $user = makeUser('candidate');

    Livewire::actingAs($user)->test(Feed::class)
        ->set('body', 'A short clip')
        ->set('media', [fakeMp4()])
        ->call('post')
        ->assertSeeHtml('data-testid="post-video"');

    expect(PostMedia::firstOrFail()->kind)->toBe('video');
});

it('refuses a file whose name says image but whose content is not', function () {
    $user = makeUser('candidate');
    $spoof = UploadedFile::fake()->createWithContent('holiday.jpg', "<?php echo 'not an image'; ?>");

    Livewire::actingAs($user)->test(Feed::class)
        ->set('body', 'Trying a fake image')
        ->set('media', [$spoof])
        ->call('post')
        ->assertHasErrors(['media']);

    expect(Post::count())->toBe(0);
    expect(PostMedia::count())->toBe(0);
    expect(Storage::disk('public')->allFiles())->toBe([]);
});

it('refuses more than four images and refuses mixing images with a video', function () {
    $user = makeUser('candidate');
    $images = collect(range(1, 5))->map(fn ($i) => UploadedFile::fake()->image("i{$i}.png", 20, 20))->all();

    Livewire::actingAs($user)->test(Feed::class)
        ->set('body', 'Too many')
        ->set('media', $images)
        ->call('post')
        ->assertHasErrors(['media']);

    Livewire::actingAs($user)->test(Feed::class)
        ->set('body', 'Mixed')
        ->set('media', [UploadedFile::fake()->image('a.png', 20, 20), fakeMp4()])
        ->call('post')
        ->assertHasErrors(['media']);

    expect(Post::count())->toBe(0);
});

it('enforces the plan storage allowance', function () {
    $user = makeUser('candidate');
    Plan::where('code', 'free')->update(['storage_mb' => 1]);   // 1 MB allowance
    $post = Post::create(['user_id' => $user->id, 'body' => 'existing', 'visibility' => Post::PUBLIC]);
    PostMedia::create(['post_id' => $post->id, 'user_id' => $user->id, 'kind' => 'image', 'path' => 'posts/x.png', 'mime' => 'image/png', 'size_bytes' => 1048576]);   // already at the 1 MB allowance

    expect(PostMediaStore::quotaBytes($user->fresh()))->toBe(1048576);
    expect(PostMediaStore::usedBytes($user->id))->toBe(1048576);

    Livewire::actingAs($user)->test(Feed::class)
        ->set('body', 'Over quota')
        ->set('media', [UploadedFile::fake()->image('big.png', 400, 400)])
        ->call('post')
        ->assertHasErrors(['media']);

    expect(PostMedia::where('user_id', $user->id)->count())->toBe(1);
});

it('deletes the stored files when a post is deleted', function () {
    $user = makeUser('candidate');
    Livewire::actingAs($user)->test(Feed::class)
        ->set('body', 'Will be removed')
        ->set('media', [UploadedFile::fake()->image('gone.png', 30, 30)])
        ->call('post');

    $media = PostMedia::firstOrFail();
    $path = $media->path;
    Storage::disk('public')->assertExists($path);

    Livewire::actingAs($user)->test(Feed::class)->call('deletePost', $media->post_id);

    expect(Post::count())->toBe(0);
    expect(PostMedia::count())->toBe(0);
    Storage::disk('public')->assertMissing($path);
});

it('carries media on a company post and shows it on the company page', function () {
    $owner = makeUser('candidate', ['name' => 'Owner Fixture']);
    $company = Company::create(['name' => 'Media Fixture Co', 'normalized_name' => 'media fixture co', 'owner_user_id' => $owner->id]);

    Livewire::actingAs($owner)->test(CompanyProfile::class)
        ->set('post_body', 'Our new office')
        ->set('post_media', [UploadedFile::fake()->image('office.png', 50, 50)])
        ->call('publishPost');

    expect(PostMedia::count())->toBe(1);

    $viewer = makeUser('candidate');
    Livewire::actingAs($viewer)->test(CompanyDetail::class, ['company' => $company])
        ->call('setTab', 'posts')
        ->assertSee('Our new office')
        ->assertSeeHtml('data-testid="company-post-image"');
});

it('counts only this user\'s stored bytes', function () {
    $a = makeUser('candidate');
    $b = makeUser('candidate');
    $post = Post::create(['user_id' => $b->id, 'body' => 'theirs', 'visibility' => Post::PUBLIC]);
    PostMedia::create(['post_id' => $post->id, 'user_id' => $b->id, 'kind' => 'image', 'path' => 'posts/b.png', 'mime' => 'image/png', 'size_bytes' => 500000]);

    expect(PostMediaStore::usedBytes($a->id))->toBe(0);
    expect(PostMediaStore::usedBytes($b->id))->toBe(500000);
});

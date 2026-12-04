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

/** A real 1 second clip made by ffmpeg (cached for the run). Skips honestly when ffmpeg is not installed. */
function realClip(string $ext = 'mp4', string $size = '160x120', int $seconds = 1): UploadedFile
{
    static $cache = [];
    $key = "$ext-$size-$seconds";
    if (! isset($cache[$key])) {
        $out = sys_get_temp_dir().'/gjh-clip-'.getmypid().'-'.$key.'.'.$ext;
        $codec = $ext === 'webm' ? '-c:v libvpx' : '-pix_fmt yuv420p -c:v libx264';
        exec('ffmpeg -v error -y -f lavfi -i '.escapeshellarg("testsrc=duration=$seconds:size=$size:rate=5").' '.$codec.' '.escapeshellarg($out).' 2>&1', $o, $code);
        if ($code !== 0 || ! is_file($out)) { test()->markTestSkipped('ffmpeg is not available to make a real clip'); }
        $cache[$key] = file_get_contents($out);
        @unlink($out);
    }

    return UploadedFile::fake()->createWithContent('clip.'.$ext, $cache[$key]);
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
        ->set('media', [realClip()])
        ->call('post')
        ->assertSeeHtml('data-testid="post-video"');

    $m = PostMedia::firstOrFail();
    expect($m->kind)->toBe('video')->and($m->duration_ms)->toBeBetween(900, 1200)->and($m->width)->toBe(160)->and($m->height)->toBe(120);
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


it('accepts a real WebM clip and stores its probed length', function () {
    $user = makeUser('candidate');
    Livewire::actingAs($user)->test(Feed::class)->set('body', 'webm clip')->set('media', [realClip('webm', '64x64', 2)])->call('post');
    $m = PostMedia::firstOrFail();
    expect($m->mime)->toBe('video/webm')->and($m->duration_ms)->toBeBetween(1900, 2300)->and($m->width)->toBe(64);
});

it('refuses a text file renamed .mp4 and a header-only fake, and stores nothing', function () {
    $user = makeUser('candidate');
    $text = UploadedFile::fake()->createWithContent('notes.mp4', "just some words, not a video\n");
    Livewire::actingAs($user)->test(Feed::class)->set('body', 'x')->set('media', [$text])->call('post')->assertHasErrors(['media']);
    Livewire::actingAs($user)->test(Feed::class)->set('body', 'y')->set('media', [fakeMp4()])->call('post')->assertHasErrors(['media']);
    expect(PostMedia::count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([]);
    expect(fn () => PostMediaStore::attach(Post::create(['user_id' => $user->id, 'body' => 'z']), $user, [fakeMp4()]))
        ->toThrow(\Illuminate\Validation\ValidationException::class);
});

it('refuses a video that is too long or too large in frame size', function () {
    $user = makeUser('candidate');
    config(['media.video_max_seconds' => 1]);
    Livewire::actingAs($user)->test(Feed::class)->set('body', 'long')->set('media', [realClip('mp4', '160x120', 3)])->call('post')->assertHasErrors(['media']);
    config(['media.video_max_seconds' => 120, 'media.video_max_width' => 100, 'media.video_max_short_side' => 100]);
    Livewire::actingAs($user)->test(Feed::class)->set('body', 'big')->set('media', [realClip()])->call('post')->assertHasErrors(['media']);
    expect(PostMedia::count())->toBe(0);
});

it('fails closed when ffprobe is missing or broken', function () {
    $user = makeUser('candidate');
    config(['media.ffprobe_path' => '/nonexistent/ffprobe']);
    Livewire::actingAs($user)->test(Feed::class)->set('body', 'v')->set('media', [realClip()])->call('post')->assertHasErrors(['media']);
    expect(PostMedia::count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([]);
    $broken = sys_get_temp_dir().'/gjh-broken-ffprobe.sh';
    file_put_contents($broken, "#!/bin/sh\nexit 1\n"); chmod($broken, 0755);
    config(['media.ffprobe_path' => $broken]);
    Livewire::actingAs($user)->test(Feed::class)->set('body', 'v2')->set('media', [realClip()])->call('post')->assertHasErrors(['media']);
    @unlink($broken);
    expect(PostMedia::count())->toBe(0);
});

it('every new video message has an Arabic translation', function () {
    $ar = json_decode(file_get_contents(base_path('lang/ar.json')), true);
    foreach (['This file could not be read as a video.', 'This file is not a real video of the type it claims to be.', 'This file has no video track.', 'This video has no readable length.',
        'A video can be at most :seconds seconds long.', 'A video can be at most :w by :h pixels.', 'Video uploads are unavailable right now because the video checker is not installed.',
        'This video took too long to check and was refused.'] as $k) {
        expect($ar)->toHaveKey($k);
        expect($ar[$k])->not->toBe($k);
    }
});

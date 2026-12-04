<?php

use App\Livewire\Admin\Moderation as ModerationPage;
use App\Livewire\Messaging\Inbox;
use App\Livewire\Social\Feed;
use App\Models\Company;
use App\Models\ContentReport;
use App\Models\Message;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\PostMedia;
use App\Services\Messaging\Messaging;
use App\Services\Moderation\Moderation;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    Storage::fake('public');
});

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toBe('jobhunter_test');
});

it('lets a user report a post, once, with a reason', function () {
    $author = makeUser('candidate');
    $reporter = makeUser('candidate');
    $post = Post::create(['user_id' => $author->id, 'body' => 'Something rude', 'visibility' => Post::PUBLIC]);

    Livewire::actingAs($reporter)->test(Feed::class)
        ->set("reportReason.post-{$post->id}", '')
        ->call('report', 'post', $post->id)
        ->assertHasErrors(['report.post-'.$post->id]);

    expect(ContentReport::count())->toBe(0);

    Livewire::actingAs($reporter)->test(Feed::class)
        ->set("reportReason.post-{$post->id}", 'Harassment')
        ->call('report', 'post', $post->id)
        ->assertSet('message', 'Reported. A moderator will look at it.');

    $report = ContentReport::firstOrFail();
    expect($report->type)->toBe('post');
    expect((int) $report->target_id)->toBe((int) $post->id);
    expect($report->status)->toBe('open');

    // the same person cannot pile up open reports on the same post
    Livewire::actingAs($reporter)->test(Feed::class)
        ->set("reportReason.post-{$post->id}", 'Again')
        ->call('report', 'post', $post->id)
        ->assertHasErrors(['report.post-'.$post->id]);

    expect(ContentReport::count())->toBe(1);
});

it('lets a user report a comment and a message', function () {
    $author = makeUser('candidate');
    $reporter = makeUser('candidate');
    $post = Post::create(['user_id' => $author->id, 'body' => 'Post', 'visibility' => Post::PUBLIC]);
    $comment = PostComment::create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => 'Rude comment']);

    Livewire::actingAs($reporter)->test(Feed::class)
        ->set("reportReason.comment-{$comment->id}", 'Abusive')
        ->call('report', 'comment', $comment->id);

    $company = Company::create(['name' => 'Moderation Fixture Co', 'normalized_name' => 'moderation fixture co', 'owner_user_id' => $author->id]);
    $conv = Messaging::start($reporter, $author, $company->id);
    $msg = Messaging::send($conv, $author, 'An unwanted sales pitch');

    Livewire::actingAs($reporter)->test(Inbox::class, ['conversation' => $conv->id])
        ->set("reportReason.message-{$msg->id}", 'Spam')
        ->call('reportMessage', $msg->id);

    expect(ContentReport::where('type', 'comment')->count())->toBe(1);
    expect(ContentReport::where('type', 'message')->count())->toBe(1);
});

it('keeps the queue staff only', function () {
    $candidate = makeUser('candidate');
    $staff = makeUser('admin');

    $this->actingAs($candidate)->get('/admin/moderation')->assertForbidden();
    $this->actingAs($staff)->get('/admin/moderation')->assertOk();

    Livewire::actingAs($candidate)->test(ModerationPage::class)->assertStatus(403);
});

it('shows the report reason and the reported content to staff', function () {
    $author = makeUser('candidate');
    $reporter = makeUser('candidate', ['name' => 'Reporter Fixture']);
    $staff = makeUser('admin');
    $post = Post::create(['user_id' => $author->id, 'body' => 'Visible to moderators', 'visibility' => Post::PUBLIC]);
    Moderation::report($reporter, 'post', $post->id, 'It is spam');

    Livewire::actingAs($staff)->test(ModerationPage::class)
        ->assertSee('It is spam')
        ->assertSee('Visible to moderators')
        ->assertSee('Reporter Fixture');
});

it('hides a reported post, closes the report and writes an audit row', function () {
    $author = makeUser('candidate');
    $reporter = makeUser('candidate');
    $second = makeUser('candidate');
    $staff = makeUser('admin');
    $post = Post::create(['user_id' => $author->id, 'body' => 'Hide me', 'visibility' => Post::PUBLIC]);
    $report = Moderation::report($reporter, 'post', $post->id, 'Spam');
    $other = Moderation::report($second, 'post', $post->id, 'Also spam');

    Livewire::actingAs($staff)->test(ModerationPage::class)
        ->set('note', 'Removed for spam')
        ->call('hide', $report->id)
        ->assertSet('message', 'Content hidden and the report closed.');

    expect($post->fresh()->hidden_at)->not->toBeNull();
    expect($report->fresh()->status)->toBe('hidden');
    expect($report->fresh()->note)->toBe('Removed for spam');
    expect($other->fresh()->status)->toBe('hidden');   // the duplicate report closes with it

    $viewer = makeUser('candidate');
    Livewire::actingAs($viewer)->test(Feed::class)->assertDontSee('Hide me');

    expect(DB::table('audit_logs')->where('action', 'moderation.hidden')->count())->toBe(1);
});

it('deletes a reported post, its media, and closes the report', function () {
    $author = makeUser('candidate');
    $reporter = makeUser('candidate');
    $staff = makeUser('admin');
    $post = Post::create(['user_id' => $author->id, 'body' => 'Delete me', 'visibility' => Post::PUBLIC]);
    Storage::disk('public')->put('posts/'.$author->id.'/x.png', 'x');
    PostMedia::create(['post_id' => $post->id, 'user_id' => $author->id, 'kind' => 'image', 'path' => 'posts/'.$author->id.'/x.png', 'mime' => 'image/png', 'size_bytes' => 1]);
    $report = Moderation::report($reporter, 'post', $post->id, 'Illegal');

    Livewire::actingAs($staff)->test(ModerationPage::class)->call('delete', $report->id);

    expect(Post::find($post->id))->toBeNull();
    expect(PostMedia::count())->toBe(0);
    Storage::disk('public')->assertMissing('posts/'.$author->id.'/x.png');
    expect($report->fresh()->status)->toBe('deleted');
    expect(DB::table('audit_logs')->where('action', 'moderation.deleted')->count())->toBe(1);
});

it('dismisses a report and leaves the content alone', function () {
    $author = makeUser('candidate');
    $reporter = makeUser('candidate');
    $staff = makeUser('admin');
    $post = Post::create(['user_id' => $author->id, 'body' => 'Fine, actually', 'visibility' => Post::PUBLIC]);
    $report = Moderation::report($reporter, 'post', $post->id, 'Not for me');

    Livewire::actingAs($staff)->test(ModerationPage::class)->call('dismiss', $report->id);

    expect($post->fresh()->hidden_at)->toBeNull();
    expect($report->fresh()->status)->toBe('dismissed');
    Livewire::actingAs($reporter)->test(Feed::class)->assertSee('Fine, actually');
});

it('takes a hidden comment and a hidden message out of view', function () {
    $author = makeUser('candidate');
    $viewer = makeUser('candidate');
    $post = Post::create(['user_id' => $author->id, 'body' => 'Post with comment', 'visibility' => Post::PUBLIC]);
    $comment = PostComment::create(['post_id' => $post->id, 'user_id' => $author->id, 'body' => 'Hidden comment text']);

    Livewire::actingAs($viewer)->test(Feed::class)->assertSee('Hidden comment text');
    $comment->forceFill(['hidden_at' => now()])->save();
    Livewire::actingAs($viewer)->test(Feed::class)->assertDontSee('Hidden comment text');

    $company = Company::create(['name' => 'Hidden Message Co', 'normalized_name' => 'hidden message co', 'owner_user_id' => $author->id]);
    $conv = Messaging::start($viewer, $author, $company->id);
    $msg = Messaging::send($conv, $author, 'Hidden message text');

    Livewire::actingAs($viewer)->test(Inbox::class, ['conversation' => $conv->id])->assertSee('Hidden message text');
    $msg->forceFill(['hidden_at' => now()])->save();
    Livewire::actingAs($viewer)->test(Inbox::class, ['conversation' => $conv->id])->assertDontSee('Hidden message text');
});

it('refuses a report about content that no longer exists', function () {
    $reporter = makeUser('candidate');

    $threw = false;
    try {
        Moderation::report($reporter, 'post', 999999, 'Ghost post');
    } catch (\Illuminate\Validation\ValidationException $e) {
        $threw = true;
    }

    expect($threw)->toBeTrue();
    expect(ContentReport::count())->toBe(0);
});

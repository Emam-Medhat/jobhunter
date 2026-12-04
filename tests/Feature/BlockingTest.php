<?php

use App\Livewire\Messaging\Inbox;
use App\Livewire\Settings\BlockedUsers;
use App\Livewire\Social\Feed;
use App\Models\Conversation;
use App\Models\Post;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\Messaging\Messaging;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

/** Phase BLK1: blocking a person. Stored one way, felt both ways. */

function blkUser(string $slug = null, bool $public = true): User
{
    $user = makeUser();
    $user->candidateProfile->update(['full_name' => $user->name]);
    if ($slug) {
        $user->forceFill(['profile_slug' => $slug, 'profile_public' => $public])->save();
    }

    return $user->fresh();
}

function blkThread(User $a, User $b): Conversation
{
    return Conversation::create(['candidate_id' => $a->id, 'employer_id' => $b->id]);
}

it('blocks from a public profile and stores one row', function () {
    $blocker = blkUser();
    $target = blkUser('blk-target');

    $this->actingAs($blocker)->post('/p/blk-target/block')->assertRedirect()->assertSessionHas('ok');
    expect(UserBlock::count())->toBe(1)
        ->and(UserBlock::first()->blocker_id)->toBe($blocker->id)
        ->and(UserBlock::first()->blocked_id)->toBe($target->id);

    // Blocking twice does not make a second row.
    $this->actingAs($blocker)->post('/p/blk-target/block')->assertRedirect();
    expect(UserBlock::count())->toBe(1);

    // The page offers Unblock once blocked.
    $this->actingAs($blocker)->get('/p/blk-target')->assertOk()->assertSee('Unblock this person');
});

it('refuses blocking yourself and blocking from a private profile', function () {
    $me = blkUser('blk-self');
    $this->actingAs($me)->post('/p/blk-self/block')->assertForbidden();

    $other = blkUser('blk-private', false);
    $this->actingAs($me)->post('/p/blk-private/block')->assertNotFound();
    expect(UserBlock::count())->toBe(0);
});

it('stops messages in both directions once one person blocks the other', function () {
    $a = blkUser();
    $b = blkUser();
    $c = blkThread($a, $b);

    Messaging::send($c, $a, 'Before the block this works.');
    UserBlock::create(['blocker_id' => $a->id, 'blocked_id' => $b->id]);

    expect(fn () => Messaging::send($c, $a, 'The blocker cannot send either.'))
        ->toThrow(ValidationException::class);
    expect(fn () => Messaging::send($c, $b, 'And the blocked person cannot send.'))
        ->toThrow(ValidationException::class);
    expect(fn () => Messaging::start($b, $a))
        ->toThrow(ValidationException::class);

    // Nothing new landed: only the message from before the block exists.
    expect($c->messages()->count())->toBe(1);
});

it('blocks and unblocks from the thread and the composer follows', function () {
    $a = blkUser();
    $b = blkUser();
    $c = blkThread($a, $b);
    Messaging::send($c, $b, 'Hello there.');

    Livewire::actingAs($a)->test(Inbox::class, ['conversation' => $c->id])
        ->call('blockCounterparty')
        ->assertSee('Messaging is unavailable with this person.')
        ->assertSee('Unblock');

    expect(UserBlock::count())->toBe(1);

    Livewire::actingAs($a)->test(Inbox::class, ['conversation' => $c->id])
        ->set('body', 'This must not go through.')
        ->call('send')->assertHasErrors('body');
    expect($c->messages()->count())->toBe(1);

    // The other side cannot send either, and sees no composer.
    Livewire::actingAs($b)->test(Inbox::class, ['conversation' => $c->id])
        ->assertSee('Messaging is unavailable with this person.')
        ->assertDontSee('Unblock');

    Livewire::actingAs($a)->test(Inbox::class, ['conversation' => $c->id])
        ->call('unblockCounterparty')
        ->assertSee('Write a message');
    expect(UserBlock::count())->toBe(0);
});

it('hides each other\'s posts from the feed in both directions', function () {
    $a = blkUser();
    $b = blkUser();
    $c = blkUser();
    Post::create(['user_id' => $a->id, 'body' => 'Post by the blocker.', 'visibility' => Post::PUBLIC]);
    Post::create(['user_id' => $b->id, 'body' => 'Post by the blocked person.', 'visibility' => Post::PUBLIC]);
    Post::create(['user_id' => $c->id, 'body' => 'Post by a bystander.', 'visibility' => Post::PUBLIC]);

    UserBlock::create(['blocker_id' => $a->id, 'blocked_id' => $b->id]);

    Livewire::actingAs($a)->test(Feed::class)
        ->assertSee('Post by the blocker.')
        ->assertDontSee('Post by the blocked person.')
        ->assertSee('Post by a bystander.');

    Livewire::actingAs($b)->test(Feed::class)
        ->assertSee('Post by the blocked person.')
        ->assertDontSee('Post by the blocker.')
        ->assertSee('Post by a bystander.');

    $blockedPost = Post::where('user_id', $b->id)->first();
    expect($blockedPost->visibleTo($a))->toBeFalse()
        ->and($blockedPost->visibleTo($b))->toBeTrue();
});

it('stops comments and reactions on a blocked person\'s post', function () {
    $a = blkUser();
    $b = blkUser();
    $post = Post::create(['user_id' => $b->id, 'body' => 'A public post.', 'visibility' => Post::PUBLIC]);
    UserBlock::create(['blocker_id' => $b->id, 'blocked_id' => $a->id]);

    Livewire::actingAs($a)->test(Feed::class)
        ->set('comments.'.$post->id, 'Sneaking a comment in.')
        ->call('comment', $post->id)
        ->assertStatus(404);

    expect($post->comments()->count())->toBe(0);
});

it('lists blocked people in settings and unblocks from there', function () {
    $a = blkUser();
    $b = blkUser();
    $block = UserBlock::create(['blocker_id' => $a->id, 'blocked_id' => $b->id]);

    Livewire::actingAs($a)->test(BlockedUsers::class)
        ->assertSee($b->displayName())
        ->call('unblock', $block->id)
        ->assertSet('message', 'Unblocked.');

    expect(UserBlock::count())->toBe(0);
});

it('does not let one user unblock another user\'s block', function () {
    $a = blkUser();
    $b = blkUser();
    $intruder = blkUser();
    $block = UserBlock::create(['blocker_id' => $a->id, 'blocked_id' => $b->id]);

    Livewire::actingAs($intruder)->test(BlockedUsers::class)
        ->call('unblock', $block->id)
        ->assertStatus(404);

    expect(UserBlock::count())->toBe(1);
});

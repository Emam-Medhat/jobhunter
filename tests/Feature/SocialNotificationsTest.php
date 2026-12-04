<?php

use App\Livewire\Candidate\NotificationSettings;
use App\Livewire\Candidate\Notifications as NotificationsPage;
use App\Livewire\Social\Connections;
use App\Livewire\Social\Feed;
use App\Models\Connection;
use App\Models\NotificationPreference;
use App\Models\Post;
use App\Models\User;
use Livewire\Livewire;

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toBe('jobhunter_test');
});

function socialUser(string $name = 'Social Fixture'): User
{
    $u = makeUser('candidate', ['name' => $name]);
    $u->candidateProfile->forceFill(['full_name' => $name, 'headline' => 'Engineer'])->save();

    return $u->fresh();
}

it('notifies the author when someone likes their post, once', function () {
    $author = socialUser('Post Author');
    $other = socialUser('Liker Fixture');
    $post = Post::create(['user_id' => $author->id, 'body' => 'Hello from the fixture feed', 'visibility' => Post::PUBLIC]);

    Livewire::actingAs($other)->test(Feed::class)->call('toggleReaction', $post->id);

    $n = $author->fresh()->notifications;
    expect($n)->toHaveCount(1);
    expect($n->first()->data['kind'])->toBe('post_activity');
    expect($n->first()->data['action'])->toBe('like');
    expect($n->first()->data['actor'])->toBe('Liker Fixture');
    // unliking does not send a second notification
    Livewire::actingAs($other)->test(Feed::class)->call('toggleReaction', $post->id);
    expect($author->fresh()->notifications)->toHaveCount(1);
});

it('notifies the author when someone comments, and never notifies you about your own post', function () {
    $author = socialUser('Comment Target');
    $other = socialUser('Commenter Fixture');
    $post = Post::create(['user_id' => $author->id, 'body' => 'Commentable post', 'visibility' => Post::PUBLIC]);

    Livewire::actingAs($author)->test(Feed::class)->call('toggleReaction', $post->id);
    Livewire::actingAs($author)->test(Feed::class)->set("comments.{$post->id}", 'my own comment')->call('comment', $post->id);
    expect($author->fresh()->notifications)->toHaveCount(0);

    Livewire::actingAs($other)->test(Feed::class)->set("comments.{$post->id}", 'Nice post')->call('comment', $post->id);
    $n = $author->fresh()->notifications;
    expect($n)->toHaveCount(1);
    expect($n->first()->data['action'])->toBe('comment');
    expect($n->first()->data['excerpt'])->toContain('Commentable post');
});

it('notifies the addressee of a request and the requester when it is accepted', function () {
    $a = socialUser('Requester Fixture');
    $b = socialUser('Addressee Fixture');

    Livewire::actingAs($a)->test(Connections::class)->call('sendRequest', $b->id);
    expect($b->fresh()->notifications)->toHaveCount(1);
    expect($b->fresh()->notifications->first()->data['action'])->toBe('request');
    expect($b->fresh()->notifications->first()->data['actor'])->toBe('Requester Fixture');

    $c = Connection::where('requester_id', $a->id)->where('addressee_id', $b->id)->firstOrFail();
    Livewire::actingAs($b)->test(Connections::class)->call('accept', $c->id);

    expect($a->fresh()->notifications)->toHaveCount(1);
    expect($a->fresh()->notifications->first()->data['action'])->toBe('accepted');
});

it('respects the social preference: turning it off sends nothing', function () {
    $author = socialUser('Quiet Author');
    $other = socialUser('Loud Fixture');
    NotificationPreference::for($author)->forceFill(['social_activity' => false])->save();
    $post = Post::create(['user_id' => $author->id, 'body' => 'Do not disturb', 'visibility' => Post::PUBLIC]);

    Livewire::actingAs($other)->test(Feed::class)->call('toggleReaction', $post->id);
    Livewire::actingAs($other)->test(Connections::class)->call('sendRequest', $author->id);

    expect($author->fresh()->notifications)->toHaveCount(0);
    expect(DB::table('notifications')->count())->toBe(0);
});

it('saves the social preference from the settings page', function () {
    $u = socialUser('Settings Fixture');
    Livewire::actingAs($u)->test(NotificationSettings::class)
        ->assertSet('social_activity', true)
        ->set('social_activity', false)
        ->call('save')
        ->assertSet('message', 'Saved.');

    expect((bool) NotificationPreference::for($u->fresh())->social_activity)->toBeFalse();
});

it('renders both kinds on the notifications page, and only for the right user', function () {
    $author = socialUser('Rendered Author');
    $other = socialUser('Rendered Liker');
    $stranger = socialUser('Stranger Fixture');
    $post = Post::create(['user_id' => $author->id, 'body' => 'Rendered post body', 'visibility' => Post::PUBLIC]);
    Livewire::actingAs($other)->test(Feed::class)->call('toggleReaction', $post->id);
    Livewire::actingAs($other)->test(Connections::class)->call('sendRequest', $author->id);

    Livewire::actingAs($author)->test(NotificationsPage::class)
        ->assertSee('Rendered Liker')
        ->assertSee('liked your post.')
        ->assertSee('sent you a connection request.');

    Livewire::actingAs($stranger)->test(NotificationsPage::class)
        ->assertDontSee('liked your post.')
        ->assertSee('No notifications yet.');
});

<?php

use App\Livewire\Social\Connections;
use App\Livewire\Social\Feed;
use App\Models\Connection;
use App\Models\Follow;
use App\Models\Post;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function sfConnect($a, $b): Connection
{
    return Connection::create(['requester_id' => $a->id, 'addressee_id' => $b->id, 'status' => Connection::ACCEPTED, 'responded_at' => now()]);
}

it('creates a post and shows it in your own feed', function () {
    $me = makeUser();

    Livewire::actingAs($me)->test(Feed::class)
        ->set('body', 'Looking for a Laravel role in Cairo.')
        ->set('visibility', Post::CONNECTIONS)
        ->call('post')->assertHasNoErrors()->assertSet('body', '');

    expect(Post::where('user_id', $me->id)->count())->toBe(1);
    $this->actingAs($me)->get(route('feed'))->assertOk()->assertSee('Looking for a Laravel role in Cairo.');
});

it('keeps a connections-only post away from strangers and shows it after accepting', function () {
    $author = makeUser('candidate', ['name' => 'Author Person']);
    $stranger = makeUser('candidate', ['name' => 'Stranger Person']);

    Livewire::actingAs($author)->test(Feed::class)->set('body', 'Connections only note')->call('post');
    $post = Post::first();

    expect($post->visibleTo($stranger))->toBeFalse();
    $this->actingAs($stranger)->get(route('feed'))->assertOk()->assertDontSee('Connections only note');

    // The stranger cannot reach it through the component either: no reaction is stored.
    Livewire::actingAs($stranger)->test(Feed::class)->call('toggleReaction', $post->id);
    expect($post->fresh()->reactions_count)->toBe(0)
        ->and(\App\Models\PostReaction::where('post_id', $post->id)->count())->toBe(0);

    sfConnect($author, $stranger);
    expect($post->fresh()->visibleTo($stranger))->toBeTrue();
    $this->actingAs($stranger)->get(route('feed'))->assertOk()->assertSee('Connections only note');
});

it('shows a public post to any signed-in user but not to guests', function () {
    $author = makeUser();
    $other = makeUser();

    Livewire::actingAs($author)->test(Feed::class)->set('body', 'Public note')->set('visibility', Post::PUBLIC)->call('post');

    $this->actingAs($other)->get(route('feed'))->assertOk()->assertSee('Public note');
    auth()->logout();
    $this->get(route('feed'))->assertRedirect();
});

it('toggles one reaction per person and keeps a real count', function () {
    $author = makeUser();
    $other = makeUser();
    sfConnect($author, $other);

    Livewire::actingAs($author)->test(Feed::class)->set('body', 'Like me')->call('post');
    $post = Post::first();

    Livewire::actingAs($other)->test(Feed::class)->call('toggleReaction', $post->id);
    expect($post->fresh()->reactions_count)->toBe(1);

    Livewire::actingAs($other)->test(Feed::class)->call('toggleReaction', $post->id);
    expect($post->fresh()->reactions_count)->toBe(0);
    expect(DB::table('post_reactions')->count())->toBe(0);
});

it('comments on a post you can see and updates the count', function () {
    $author = makeUser();
    $other = makeUser();
    sfConnect($author, $other);

    Livewire::actingAs($author)->test(Feed::class)->set('body', 'Comment please')->call('post');
    $post = Post::first();

    Livewire::actingAs($other)->test(Feed::class)
        ->set("comments.{$post->id}", 'Great point')
        ->call('comment', $post->id);

    expect($post->fresh()->comments_count)->toBe(1);
    $this->actingAs($author)->get(route('feed'))->assertOk()->assertSee('Great point');
});

it('lets the author delete a post and refuses anyone else', function () {
    $author = makeUser();
    $other = makeUser();
    sfConnect($author, $other);

    Livewire::actingAs($author)->test(Feed::class)->set('body', 'Temporary')->call('post');
    $post = Post::first();

    // Livewire swallows the abort, so the check is the outcome: the post is still there.
    Livewire::actingAs($other)->test(Feed::class)->call('deletePost', $post->id);
    expect(Post::whereKey($post->id)->exists())->toBeTrue();

    Livewire::actingAs($author)->test(Feed::class)->call('deletePost', $post->id);
    expect(Post::count())->toBe(0);
});

it('escapes a post body', function () {
    $me = makeUser();

    Livewire::actingAs($me)->test(Feed::class)->set('body', '<script>alert(1)</script>hello')->call('post');

    $html = $this->actingAs($me)->get(route('feed'))->assertOk()->getContent();
    expect($html)->not->toContain('<script>alert(1)</script>')
        ->and($html)->toContain('&lt;script&gt;alert(1)&lt;/script&gt;');
});

it('sends, accepts, declines and withdraws connection requests', function () {
    $a = makeUser('candidate', ['name' => 'Alice Person']);
    $b = makeUser('candidate', ['name' => 'Bob Person']);

    Livewire::actingAs($a)->test(Connections::class)->call('sendRequest', $b->id);
    expect(Connection::where('status', Connection::PENDING)->count())->toBe(1);
    expect(Connection::areConnected($a->id, $b->id))->toBeFalse();

    // Sending twice does not create a second row.
    Livewire::actingAs($a)->test(Connections::class)->call('sendRequest', $b->id);
    expect(Connection::count())->toBe(1);

    $c = Connection::first();
    // Only the addressee can accept: the requester's own attempt changes nothing.
    Livewire::actingAs($a)->test(Connections::class)->call('accept', $c->id);
    expect($c->fresh()->status)->toBe(Connection::PENDING);

    Livewire::actingAs($b)->test(Connections::class)->call('accept', $c->id);
    expect(Connection::areConnected($a->id, $b->id))->toBeTrue();

    Livewire::actingAs($a)->test(Connections::class)->call('remove', $c->id);
    expect(Connection::count())->toBe(0);

    Livewire::actingAs($a)->test(Connections::class)->call('sendRequest', $b->id);
    $c2 = Connection::first();
    Livewire::actingAs($b)->test(Connections::class)->call('decline', $c2->id);
    expect($c2->fresh()->status)->toBe(Connection::DECLINED);
});

it('refuses a connection request to yourself and to a missing user', function () {
    $a = makeUser();

    Livewire::actingAs($a)->test(Connections::class)->call('sendRequest', $a->id);
    Livewire::actingAs($a)->test(Connections::class)->call('sendRequest', 99999);
    expect(Connection::count())->toBe(0);
});

it('follows and unfollows without needing acceptance', function () {
    $a = makeUser();
    $b = makeUser();

    Livewire::actingAs($a)->test(Connections::class)->call('toggleFollow', $b->id);
    expect($a->follows($b->id))->toBeTrue();
    expect(Follow::count())->toBe(1);

    Livewire::actingAs($a)->test(Connections::class)->call('toggleFollow', $b->id);
    expect($a->follows($b->id))->toBeFalse();
});

it('finds people by name and never lists yourself', function () {
    $me = makeUser('candidate', ['name' => 'Search Me']);
    $me->candidateProfile->update(['full_name' => 'Search Me']);
    $other = makeUser('candidate', ['name' => 'Search Target']);
    $other->candidateProfile->update(['full_name' => 'Search Target']);

    $html = Livewire::actingAs($me)->test(Connections::class)->set('q', 'Search')->html();

    expect($html)->toContain('Search Target')->and($html)->not->toContain('Search Me');
});

it('runs on the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toEndWith('_test');
});

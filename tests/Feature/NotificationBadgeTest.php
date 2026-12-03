<?php

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

function unreadFor(User $u, int $n = 1): void
{
    for ($i = 0; $i < $n; $i++) {
        DatabaseNotification::create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'type' => 'App\\Notifications\\JobAlert',
            'notifiable_type' => User::class,
            'notifiable_id' => $u->id,
            'data' => ['title' => 'New job', 'body' => 'A job matched your saved search'],
            'read_at' => null,
        ]);
    }
}

it('shows the real unread count in the sidebar badge', function () {
    $u = User::factory()->create();
    unreadFor($u, 3);

    $r = $this->actingAs($u)->get('/dashboard')->assertOk();
    $r->assertSee('data-testid="nav-notifications-badge"', false);
    $r->assertSee('>3</span>', false);
    $r->assertSee('data-testid="nav-notifications"', false);
});

it('hides the badge when nothing is unread', function () {
    $u = User::factory()->create();
    $r = $this->actingAs($u)->get('/dashboard')->assertOk();
    $r->assertDontSee('data-testid="nav-notifications-badge"', false);
    $r->assertSee('data-testid="nav-notifications"', false);
});

it('does not count another user\'s notifications and drops the badge once they are read', function () {
    $a = User::factory()->create();
    $b = User::factory()->create();
    unreadFor($b, 2);

    $this->actingAs($a)->get('/dashboard')->assertOk()->assertDontSee('data-testid="nav-notifications-badge"', false);

    unreadFor($a, 1);
    $this->actingAs($a)->get('/dashboard')->assertOk()->assertSee('>1</span>', false);

    $a->unreadNotifications->markAsRead();
    $this->actingAs($a)->get('/dashboard')->assertOk()->assertDontSee('data-testid="nav-notifications-badge"', false);
});

it('caps the badge at 99+ instead of printing a huge number', function () {
    $u = User::factory()->create();
    unreadFor($u, 101);
    $r = $this->actingAs($u)->get('/dashboard')->assertOk();
    $r->assertSee('>99+</span>', false);
});

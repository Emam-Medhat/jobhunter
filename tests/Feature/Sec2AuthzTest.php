<?php

use App\Livewire\Candidate\Applications;
use App\Livewire\Candidate\Cvs;
use App\Livewire\Candidate\SavedSearches;
use App\Livewire\Messaging\Inbox;
use App\Models\Application;
use App\Models\Cv;
use App\Models\SavedSearch;
use App\Services\Messaging\Messaging;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('applications: another user cannot move or archive a record by changing its id', function () {
    $a = makeUser(); $b = makeUser();
    $app = Application::create(['user_id' => $a->id, 'title' => 'Mine', 'company_name' => 'Co', 'stage' => 'wishlist']);
    Livewire::actingAs($b)->test(Applications::class)->call('move', $app->id, 'applied')->assertNotFound();
    Livewire::actingAs($b)->test(Applications::class)->call('archive', $app->id)->assertNotFound();
    Livewire::actingAs($b)->test(Applications::class)->call('open', $app->id)->assertNotFound();
    expect($app->fresh()->stage)->toBe('wishlist')->and($app->fresh()->archived_at)->toBeNull();
});

it('messages: a third user cannot open, read or send into a conversation', function () {
    $a = makeUser(); $b = makeUser(); $x = makeUser();
    $c = Messaging::start($a, $b);
    Messaging::send($c, $b, 'private words');
    Livewire::actingAs($x)->test(Inbox::class)->call('open', $c->id)->assertNotFound();
    Livewire::actingAs($x)->test(Inbox::class, ['conversation' => $c->id])->assertNotFound();
    $before = DB::table('messages')->count();
    Livewire::actingAs($x)->test(Inbox::class)->set('conversation', $c->id)->set('body', 'intruder')->call('send')->assertNotFound();
    expect(DB::table('messages')->count())->toBe($before);
    $this->actingAs($x)->get('/messages')->assertOk()->assertDontSee('private words');
});

it('CVs: another user cannot optimize, delete or make default someone else\'s CV', function () {
    Storage::fake(Cv::DISK);
    Storage::disk(Cv::DISK)->put('cvs/p.pdf', 'x');
    $a = makeUser(); $b = makeUser();
    $cv = Cv::create(['user_id' => $a->id, 'version' => 1, 'original_name' => 'p.pdf', 'storage_path' => 'cvs/p.pdf', 'mime' => 'application/pdf', 'size_bytes' => 1, 'sha256' => hash('sha256', 'x')]);
    $this->actingAs($b)->get("/cvs/{$cv->id}/optimize")->assertNotFound();
    try { Livewire::actingAs($b)->test(Cvs::class)->call('delete', $cv->id); } catch (\Throwable $e) {}
    try { Livewire::actingAs($b)->test(Cvs::class)->call('makeDefault', $cv->id); } catch (\Throwable $e) {}
    expect(Cv::find($cv->id))->not->toBeNull()->and(Cv::find($cv->id)->user_id)->toBe($a->id);
});

it('saved searches: another user cannot change or delete a search by id', function () {
    $a = makeUser(); $b = makeUser();
    $s = SavedSearch::create(['user_id' => $a->id, 'name' => 'Mine', 'filters' => ['q' => 'x'], 'frequency' => 'daily']);
    try { Livewire::actingAs($b)->test(SavedSearches::class)->call('delete', $s->id); } catch (\Throwable $e) {}
    try { Livewire::actingAs($b)->test(SavedSearches::class)->call('setFrequency', $s->id, 'off'); } catch (\Throwable $e) {}
    expect(SavedSearch::find($s->id))->not->toBeNull()->and($s->fresh()->frequency)->toBe('daily');
    Livewire::actingAs($b)->test(SavedSearches::class)->assertDontSee('Mine');
});

it('notifications: another user\'s notification is neither listed nor counted nor marked read', function () {
    $a = makeUser(); $b = makeUser();
    $a->notify(new \App\Notifications\SavedSearchMatches(SavedSearch::create(['user_id' => $a->id, 'name' => 'Secret search', 'filters' => [], 'frequency' => 'off']), 4));
    $this->actingAs($b)->get('/notifications')->assertOk()->assertDontSee('Secret search');
    expect($b->visibleUnreadCount())->toBe(0);
    Livewire::actingAs($b)->test(\App\Livewire\Candidate\Notifications::class)->call('markAllRead');
    expect($a->unreadNotifications()->count())->toBe(1);
});

it('admin-only routes: candidates and guests cannot reach user detail, sources or the audit log, and a candidate cannot call admin actions', function () {
    $cand = makeUser(); $target = makeUser();
    foreach (['/admin/users/'.$target->id, '/admin/sources', '/admin/audit-logs', '/admin/users'] as $url) {
        $this->actingAs($cand)->get($url)->assertForbidden();
    }
    auth()->logout();
    $this->get('/admin/users/'.$target->id)->assertRedirect('/login');
    Livewire::actingAs($cand)->test(\App\Livewire\Admin\Sources::class)->assertForbidden();
});

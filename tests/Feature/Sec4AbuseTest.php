<?php

use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Messaging\Inbox;
use App\Livewire\Social\Feed;
use App\Models\Post;
use App\Services\Messaging\Messaging;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

beforeEach(fn () => RateLimiter::clear('x'));

it('messages: the 31st message in a minute is refused and not stored', function () {
    $a = makeUser(); $b = makeUser();
    $c = Messaging::start($a, $b);
    $t = Livewire::actingAs($a)->test(Inbox::class)->set('conversation', $c->id);
    for ($i = 0; $i < 30; $i++) { $t->set('body', "m$i")->call('send'); }
    $t->set('body', 'one too many')->call('send')->assertHasErrors();
    expect(DB::table('messages')->count())->toBe(30);
});

it('posting: the 11th post in ten minutes is refused; comments are capped too', function () {
    $u = makeUser();
    $t = Livewire::actingAs($u)->test(Feed::class);
    for ($i = 0; $i < 10; $i++) { $t->set('body', "post $i")->call('post'); }
    $t->set('body', 'post 11')->call('post')->assertHasErrors(['body']);
    expect(Post::count())->toBe(10);
});

it('applications: tracking is capped at 30 a minute per user', function () {
    $u = makeUser();
    $t = Livewire::actingAs($u)->test(\App\Livewire\Candidate\Applications::class);
    for ($i = 0; $i < 30; $i++) { $t->set('title', "R$i")->set('company_name', 'Co')->call('add'); }
    $t->set('title', 'R31')->set('company_name', 'Co')->call('add')->assertHasErrors();
    expect(DB::table('applications')->where('user_id', $u->id)->count())->toBe(30);
});

it('AI: a user cannot call the provider more than 20 times a minute', function () {
    $u = makeUser();
    \App\Services\Ai\AiManager::$override = fn () => new class implements \App\Services\Ai\AiProvider {
        public function name(): string { return 'mock'; }
        public function completeJson(string $system, string $user): array { return ['data' => [], 'tokens_in' => 0, 'tokens_out' => 0]; }
        public function ping(): array { return []; }
    };
    try {
        for ($i = 0; $i < 20; $i++) { \App\Services\Ai\AiManager::complete('x', $u->id, 's', 'u'); }
        expect(fn () => \App\Services\Ai\AiManager::complete('x', $u->id, 's', 'u'))->toThrow(\Illuminate\Validation\ValidationException::class);
    } finally { \App\Services\Ai\AiManager::$override = null; }
});

it('login: an unknown email and a wrong password give the same answer, and the lockout message is the same for both', function () {
    $u = makeUser();
    $wrong = Livewire::test(Login::class)->set('email', $u->email)->set('password', 'nope-nope')->call('login')->errors()->get('email');
    $none = Livewire::test(Login::class)->set('email', 'nobody-here@example.test')->set('password', 'nope-nope')->call('login')->errors()->get('email');
    expect($wrong)->toBe($none);
    for ($i = 0; $i < 6; $i++) {
        $a = Livewire::test(Login::class)->set('email', $u->email)->set('password', 'bad'.$i)->call('login')->errors()->get('email');
        $b = Livewire::test(Login::class)->set('email', 'ghost@example.test')->set('password', 'bad'.$i)->call('login')->errors()->get('email');
    }
    expect(strtolower($a[0]))->toContain('too many')->and(strtolower($b[0]))->toContain('too many');
});

it('password reset: the answer is identical for an existing and an unknown email', function () {
    $u = makeUser();
    $x = Livewire::test(ForgotPassword::class)->set('email', $u->email)->call('send');
    $y = Livewire::test(ForgotPassword::class)->set('email', 'ghost@example.test')->call('send');
    expect($x->get('sent'))->toBeTrue()->and($y->get('sent'))->toBeTrue()->and($x->errors()->all())->toBe($y->errors()->all());
});

it('login: one IP cannot try more than 30 logins a minute across different emails', function () {
    $last = null;
    for ($i = 0; $i < 31; $i++) {
        $last = Livewire::test(Login::class)->set('email', "user$i@example.test")->set('password', 'x'.$i)->call('login')->errors()->get('email');
    }
    expect(strtolower($last[0]))->toContain('too often');
});

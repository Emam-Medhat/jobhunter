<?php

use App\Services\Jobs\HtmlSanitizer;

$payloads = [
    '<script>alert(1)</script>', '<img src=x onerror=alert(1)>', '<svg onload=alert(1)>', '<b <img src=x onerror=alert(1)>>', '<p onclick="alert(1)">x</p>',
    '<a href="javascript:alert(1)">x</a>', '<iframe src="javascript:alert(1)"></iframe>', '<scr<script>ipt>alert(1)</scr</script>ipt>', '<math><mi xlink:href="javascript:alert(1)">x</mi></math>',
    '<style>@import "http://evil"</style>', '<p style="background:url(javascript:alert(1))">x</p>', '<form action="http://evil"><button>go</button></form>', '<object data="x"></object>',
    '"><script>alert(1)</script>', '<ScRiPt>alert(1)</sCrIpT>', '<b/onmouseover=alert(1)>hi</b>', '<noscript><p title="</noscript><img src=x onerror=alert(1)>">', '<template><script>alert(1)</script></template>',
];

it('strips every script-bearing construct from feed job descriptions', function () use ($payloads) {
    foreach ($payloads as $p) {
        $out = HtmlSanitizer::clean('<p>Hello</p>'.$p.'<strong>ok</strong>');
        expect(strtolower($out))->not->toContain('<script')->not->toContain('onerror')->not->toContain('onload')->not->toContain('onclick')->not->toContain('onmouseover')
            ->not->toContain('javascript:')->not->toContain('<img')->not->toContain('<svg')->not->toContain('<iframe')->not->toContain('<a ')->not->toContain('style=')->not->toContain('<form');
        expect($out)->toContain('<p>Hello</p>');   // a malformed tag may swallow what follows it; that is fine, it must never survive as markup
    }
});

it('keeps basic formatting and removes all attributes', function () {
    $out = HtmlSanitizer::clean('<h2 class="x" id="y">Role</h2><ul><li data-a="1">One</li></ul><p>a<br/>b</p>');
    expect($out)->toBe('<h2>Role</h2><ul><li>One</li></ul><p>a<br>b</p>');
});

function xssPayload(): string { return '<script>alert("xss")</script><img src=x onerror=alert(2)>'; }
function xssExpect($response): void
{
    $html = $response->getContent();
    expect($html)->not->toContain('<script>alert("xss")')->not->toContain('<img src=x onerror')->and($html)->toContain('&lt;script&gt;alert(');
}

it('escapes a hostile post body, comment, saved search name and notification text', function () {
    $u = makeUser(); $other = makeUser();
    $post = \App\Models\Post::create(['user_id' => $other->id, 'body' => xssPayload(), 'visibility' => \App\Models\Post::PUBLIC]);
    \App\Models\PostComment::create(['post_id' => $post->id, 'user_id' => $other->id, 'body' => xssPayload()]);
    $this->actingAs($u)->get('/feed')->assertOk()->tap(fn ($r) => xssExpect($r));
    \App\Models\SavedSearch::create(['user_id' => $u->id, 'name' => xssPayload(), 'filters' => ['q' => xssPayload()], 'frequency' => 'off']);
    $this->actingAs($u)->get('/saved-searches')->assertOk()->tap(fn ($r) => xssExpect($r));
    $s = \App\Models\SavedSearch::first();
    $u->notify(new \App\Notifications\SavedSearchMatches($s, 3));
    $this->actingAs($u)->get('/notifications')->assertOk()->tap(fn ($r) => xssExpect($r));
});

it('escapes hostile job fields from a feed on the list and the job page', function () {
    $u = makeUser();
    $id = \Illuminate\Support\Facades\DB::table('jobs')->insertGetId([
        'title' => 'T '.xssPayload(), 'normalized_title' => 'tx', 'company_name' => 'C '.xssPayload(), 'location' => 'L '.xssPayload(),
        'description' => '<p>Fine</p><script>alert("xss")</script><img src=x onerror=alert(2)>',
        'application_url' => 'https://example.com/x', 'fingerprint' => hash('sha256', 'xss'), 'first_discovered_at' => now(), 'last_seen_at' => now(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $page = $this->actingAs($u)->get('/jobs/'.$id)->assertOk();
    expect($page->getContent())->not->toContain('<script>alert("xss")')->not->toContain('<img src=x onerror')->toContain('<p>Fine</p>')->toContain('&lt;script&gt;alert(');
    $list = \Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\Jobs::class)->set('q', 'zzz')->html();
    expect($list)->not->toContain('<script>alert("xss")');
});

it('escapes hostile messages, company about text and profile fields', function () {
    $a = makeUser(); $b = makeUser();
    $c = \App\Services\Messaging\Messaging::start($a, $b);
    \App\Services\Messaging\Messaging::send($c, $b, xssPayload());
    $r = \Livewire\Livewire::actingAs($a)->test(\App\Livewire\Messaging\Inbox::class, ['conversation' => $c->id]);
    expect($r->html())->not->toContain('<script>alert("xss")')->not->toContain('<img src=x onerror');
    $co = \App\Models\Company::create(['name' => 'Evil '.xssPayload(), 'normalized_name' => 'evil', 'about' => xssPayload(), 'description' => xssPayload()]);
    $this->actingAs($a)->get('/companies/'.$co->id)->assertOk()->tap(fn ($r) => xssExpect($r));
});

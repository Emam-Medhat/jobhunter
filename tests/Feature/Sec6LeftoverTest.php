<?php

use App\Livewire\Admin\Moderation;
use App\Livewire\Employer\CompanyProfile;
use App\Livewire\Social\Feed;
use App\Models\Application;
use App\Models\Company;
use App\Models\Post;
use App\Models\PostComment;
use App\Models\Skill;
use App\Models\User;
use App\Models\UserBlock;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function sec6Payload(): string { return '<script>alert("xss")</script><img src=x onerror=alert(2)>'; }
function sec6Public(User $u, array $profile = []): User
{
    $u->candidateProfile->update(array_merge(['full_name' => $u->name, 'headline' => 'Dev'], $profile));
    $u->forceFill(['profile_public' => true, 'profile_slug' => 'sec6-'.$u->id])->save();

    return $u->fresh();
}
function sec6Company(string $name = 'Sec6 Co'): array
{
    $owner = makeUser();
    $c = Company::create(['name' => $name, 'normalized_name' => mb_strtolower($name), 'owner_user_id' => $owner->id]);

    return [$owner->fresh(), $c];
}

it('XSS: hostile public profile fields, experience, education, project and recommendation render escaped', function () {
    $owner = makeUser(); $viewer = makeUser();
    $owner = sec6Public($owner, ['headline' => sec6Payload(), 'current_city' => sec6Payload(), 'current_position' => sec6Payload()]);
    $p = $owner->candidateProfile;
    $p->experiences()->create(['title' => sec6Payload(), 'company' => sec6Payload(), 'location' => sec6Payload(), 'description' => sec6Payload(), 'start_date' => '2021-01-01']);
    $p->educations()->create(['institution' => sec6Payload(), 'degree' => sec6Payload(), 'field_of_study' => sec6Payload()]);
    $p->projects()->create(['name' => sec6Payload(), 'description' => sec6Payload(), 'position' => 1]);
    \App\Models\ProfileRecommendation::create(['candidate_profile_id' => $p->id, 'author_id' => $viewer->id, 'relationship' => sec6Payload(), 'body' => sec6Payload(), 'status' => 'accepted']);
    foreach ([null, $viewer] as $who) {
        $r = ($who ? $this->actingAs($who) : $this)->get('/p/'.$owner->profile_slug)->assertOk();
        $h = $r->getContent();
        expect($h)->not->toContain('<script>alert("xss")')->not->toContain('<img src=x onerror')->toContain('&lt;script&gt;alert(');
    }
});

it('XSS: a hostile employer company post, tagline and about render escaped on the company page and the editor', function () {
    [$owner, $c] = sec6Company();
    $c->update(['tagline' => sec6Payload(), 'about' => sec6Payload()]);
    Livewire::actingAs($owner)->test(CompanyProfile::class)->set('post_body', sec6Payload())->call('publishPost')->assertHasNoErrors();
    $viewer = makeUser();
    $r = Livewire::actingAs($viewer)->test(\App\Livewire\Candidate\CompanyDetail::class, ['company' => $c])->call('setTab', 'posts');
    $html = $r->html();
    expect($html)->not->toContain('<script>alert("xss")')->not->toContain('<img src=x onerror')->toContain('&lt;script&gt;alert(');
    $page = Livewire::actingAs($owner)->test(CompanyProfile::class)->html();
    expect($page)->not->toContain('<script>alert("xss")')->not->toContain('<img src=x onerror');
});

it('XSS: a hostile message body is escaped in the inbox', function () {
    $a = makeUser(); $b = makeUser();
    $conv = \App\Services\Messaging\Messaging::start($a, $b);
    \App\Services\Messaging\Messaging::send($conv, $a, sec6Payload());
    $html = Livewire::actingAs($b)->test(\App\Livewire\Messaging\Inbox::class, ['conversation' => $conv->id])->html();
    expect($html)->not->toContain('<script>alert("xss")')->not->toContain('<img src=x onerror')->toContain('&lt;script&gt;alert(');
});

it('company edit and posts: a non-owner cannot save, publish or delete another company\'s content', function () {
    [$owner, $c] = sec6Company('Owned Co');
    $other = makeUser();
    [$o2, $c2] = sec6Company('Other Co');
    $post = Post::create(['user_id' => $owner->id, 'company_id' => $c->id, 'body' => 'Real post', 'visibility' => Post::PUBLIC]);
    // a user with no company cannot reach the editor at all
    Livewire::actingAs($other)->test(CompanyProfile::class)->assertForbidden();
    // another company's owner cannot delete this company's post by id
    Livewire::actingAs($o2)->test(CompanyProfile::class)->call('deletePost', $post->id)->assertNotFound();
    expect(Post::find($post->id))->not->toBeNull()->and($c->fresh()->name)->toBe('Owned Co');
    expect($this->actingAs($other)->get('/employer/company-profile')->status())->toBeIn([403, 404]);
});

it('posts: a non-author cannot delete a post by id; comments have no edit or delete route', function () {
    $a = makeUser(); $b = makeUser();
    $post = Post::create(['user_id' => $a->id, 'body' => 'Mine', 'visibility' => Post::PUBLIC]);
    $cm = PostComment::create(['post_id' => $post->id, 'user_id' => $a->id, 'body' => 'my comment']);
    try { Livewire::actingAs($b)->test(Feed::class)->call('deletePost', $post->id); } catch (\Throwable $e) {}
    expect(Post::find($post->id))->not->toBeNull();
    expect(method_exists(Feed::class, 'deleteComment') || method_exists(Feed::class, 'editPost') || method_exists(Feed::class, 'updatePost'))->toBeFalse();
    expect(PostComment::find($cm->id)->body)->toBe('my comment');
});

it('profile actions: block, recommend and endorse refuse yourself, private profiles and skills the person does not list', function () {
    $owner = sec6Public(makeUser()); $me = makeUser(); $priv = makeUser();
    $priv->forceFill(['profile_public' => false, 'profile_slug' => 'sec6-private'])->save();
    $this->actingAs($owner)->post('/p/'.$owner->profile_slug.'/block')->assertForbidden();
    $this->actingAs($owner)->post('/p/'.$owner->profile_slug.'/recommend', ['body' => str_repeat('good person ', 3)])->assertForbidden();
    $this->actingAs($me)->post('/p/sec6-private/block')->assertNotFound();
    $this->actingAs($me)->post('/p/sec6-private/recommend', ['body' => str_repeat('good person ', 3)])->assertNotFound();
    $skill = Skill::create(['name' => 'Sec6 Skill', 'slug' => 'sec6-skill']);
    $this->actingAs($me)->post('/p/'.$owner->profile_slug.'/endorse/'.$skill->id)->assertNotFound();
    expect(UserBlock::count())->toBe(0)->and(DB::table('skill_endorsements')->count())->toBe(0);
});

it('profile actions: a guest is sent to login and nothing is written', function () {
    $owner = sec6Public(makeUser());
    $this->post('/p/'.$owner->profile_slug.'/block')->assertRedirect();
    $this->post('/p/'.$owner->profile_slug.'/recommend', ['body' => str_repeat('good person ', 3)])->assertRedirect();
    expect(UserBlock::count())->toBe(0)->and(\App\Models\ProfileRecommendation::count())->toBe(0);
});

it('API: a token reads only its owner\'s records, inactive jobs are 404 and writes are refused', function () {
    $a = makeUser(); $b = makeUser();
    Application::create(['user_id' => $a->id, 'title' => 'A-secret', 'company_name' => 'Co', 'stage' => 'wishlist']);
    Application::create(['user_id' => $b->id, 'title' => 'B-secret', 'company_name' => 'Co', 'stage' => 'wishlist']);
    $this->getJson('/api/applications')->assertUnauthorized();
    $this->withToken('bogus')->getJson('/api/me')->assertUnauthorized();
    $tok = $b->createToken('t')->plainTextToken;
    $r = $this->withToken($tok)->getJson('/api/applications')->assertOk();
    expect($r->getContent())->toContain('B-secret')->not->toContain('A-secret');
    $this->withToken($tok)->postJson('/api/applications', ['title' => 'x'])->assertStatus(405);
    $this->withToken($tok)->deleteJson('/api/applications/1')->assertStatus(404);
    $id = DB::table('jobs')->insertGetId(['title' => 'Closed', 'normalized_title' => 'c', 'company_name' => 'C', 'application_url' => 'https://example.com/x', 'fingerprint' => hash('sha256', 'sec6'), 'first_discovered_at' => now(), 'last_seen_at' => now(), 'status' => 'closed', 'created_at' => now(), 'updated_at' => now()]);
    $this->withToken($tok)->getJson('/api/jobs/'.$id)->assertNotFound();
});

it('moderation: non-staff cannot hide, delete or dismiss a report; staff can', function () {
    $author = makeUser(); $user = makeUser();
    $post = Post::create(['user_id' => $author->id, 'body' => 'spam', 'visibility' => Post::PUBLIC]);
    \App\Services\Moderation\Moderation::report($user, 'post', $post->id, 'spam spam spam');
    $rep = \App\Models\ContentReport::firstOrFail();
    $this->actingAs($user)->get('/admin/moderation')->assertForbidden();
    foreach (['hide', 'delete', 'dismiss'] as $m) {
        try { Livewire::actingAs($user)->test(Moderation::class)->call($m, $rep->id)->assertForbidden(); } catch (\Throwable $e) {}
    }
    expect(Post::find($post->id))->not->toBeNull()->and(Post::find($post->id)->hidden_at)->toBeNull();
    $admin = makeUser('admin');
    Livewire::actingAs($admin)->test(Moderation::class)->call('hide', $rep->id);
    expect(Post::find($post->id)->hidden_at)->not->toBeNull();
});

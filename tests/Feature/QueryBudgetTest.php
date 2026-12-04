<?php

use App\Livewire\Candidate\CompanyDetail;
use App\Livewire\Messaging\Inbox;
use App\Livewire\Social\Connections;
use App\Livewire\Social\Feed;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Connection;
use App\Models\Post;
use App\Services\Messaging\Messaging;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

/** Counts the queries a screen really runs, so an N+1 shows up as a number instead of a guess. */
function countQueries(callable $fn): int
{
    $n = 0;
    DB::listen(function () use (&$n) { $n++; });
    $fn();

    return $n;
}

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toBe('jobhunter_test');
});

it('reports the query count for each social screen', function () {
    $me = makeUser('candidate');
    $people = collect(range(1, 12))->map(fn ($i) => makeUser('candidate', ['name' => "Person {$i}"]));
    foreach ($people as $p) {
        Connection::create(['requester_id' => $me->id, 'addressee_id' => $p->id, 'status' => Connection::ACCEPTED]);
        Post::create(['user_id' => $p->id, 'body' => 'Post from '.$p->name, 'visibility' => Post::PUBLIC]);
    }
    $company = Company::create(['name' => 'Query Fixture Co', 'normalized_name' => 'query fixture co', 'owner_user_id' => $people->first()->id]);
    $conv = Messaging::start($me, $people->first(), $company->id);
    Messaging::send($conv, $people->first(), 'hello there');

    $feed = countQueries(fn () => Livewire::actingAs($me)->test(Feed::class));
    $connections = countQueries(fn () => Livewire::actingAs($me)->test(Connections::class));
    $companyQ = countQueries(fn () => Livewire::actingAs($me)->test(CompanyDetail::class, ['company' => $company]));
    $inbox = countQueries(fn () => Livewire::actingAs($me)->test(Inbox::class));

    fwrite(STDERR, "\nQUERIES feed={$feed} connections={$connections} company={$companyQ} inbox={$inbox}\n");

    expect($feed)->toBeLessThan(40);
    expect($connections)->toBeLessThan(60);
    expect($companyQ)->toBeLessThan(60);
    expect($inbox)->toBeLessThan(40);
});

<?php

use App\Livewire\Admin\Users as AdminUsers;
use App\Livewire\Candidate\Jobs as JobsPage;
use App\Livewire\Candidate\Matches;
use App\Livewire\Social\Feed;
use App\Models\JobMatch;
use App\Models\User;
use App\Services\Matching\MatchService;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

require_once __DIR__.'/Phase4MatchingTest.php';

/** Runs a page render and returns queries, milliseconds, slowest query and any SELECT that scans a whole table. */
function measure(callable $fn): array
{
    $log = [];
    DB::listen(function ($q) use (&$log) { $log[] = [$q->sql, $q->bindings, $q->time]; });
    $fn(); $log = [];   // warm-up, then the real run
    $t = microtime(true); $fn(); $ms = (microtime(true) - $t) * 1000;
    if (getenv('PERF_DUMP')) { foreach ($log as $l) { fwrite(STDERR, sprintf("\n[q %.1fms] %s", $l[2], substr($l[0], 0, 170))); } fwrite(STDERR, "\n---\n"); }
    $count = count($log); $slowest = round(max(array_column($log, 2) ?: [0]), 2);
    $scans = [];
    foreach ($log as [$sql, $b]) {
        if (! str_starts_with($sql, 'select')) { continue; }
        foreach (DB::select('explain '.$sql, $b) as $e) {
            if (($e->type ?? '') === 'ALL' && ($e->rows ?? 0) > 200) { $scans[] = $e->table.' rows~'.$e->rows.' :: '.substr($sql, 0, 110); }
        }
    }

    return ['queries' => $count, 'ms' => round($ms, 1), 'slowest_query_ms' => $slowest, 'full_scans' => array_values(array_unique($scans))];
}

it('keeps the hot pages inside a query budget on a seeded modest server', function () {
    $s = max(1, (int) (getenv('PERF_SCALE') ?: 1));
    $me = makeUser(); candidateWithCv($me);
    $rows = [];
    foreach (range(1, 3700 * $s) as $i) {
        $rows[] = ['title' => ($i % 3 ? 'Backend Developer' : 'Sales Manager')." $i", 'normalized_title' => "t$i", 'company_name' => 'C'.($i % 50), 'location' => 'Cairo, Egypt', 'country' => 'Egypt', 'workplace_type' => 'onsite', 'application_url' => "https://e.test/$i",
'description' => 'PHP Laravel MySQL docker. 3 years of experience.', 'fingerprint' => hash('sha256', "p$i"), 'status' => 'active', 'first_discovered_at' => now(), 'last_seen_at' => now(), 'published_at' => now(), 'created_at' => now(), 'updated_at' => now()];;
    }
    foreach (array_chunk($rows, 500) as $ch) { DB::table('jobs')->insert($ch); }
    MatchService::recompute($me);
    $pw = bcrypt('x');
    $users = [];
    foreach (range(1, 2000 * $s) as $i) { $users[] = ['name' => "User $i", 'email' => "perf$i@example.test", 'password' => $pw, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]; }
    foreach (array_chunk($users, 500) as $ch) { DB::table('users')->insert($ch); }
    $ids = DB::table('users')->where('email', 'like', 'perf%')->pluck('id')->all();
    $posts = [];
    foreach (range(1, 1500 * $s) as $i) { $posts[] = ['user_id' => $ids[$i % (2000 * $s)], 'body' => "Post $i", 'visibility' => $i % 2 ? 'public' : 'connections', 'created_at' => now()->subMinutes($i), 'updated_at' => now()]; }
    foreach (array_chunk($posts, 500) as $ch) { DB::table('posts')->insert($ch); }
    $pids = DB::table('posts')->pluck('id')->all();
    $cm = [];
    foreach (range(1, 6000 * $s) as $i) { $cm[] = ['post_id' => $pids[$i % (1500 * $s)], 'user_id' => $ids[$i % (2000 * $s)], 'body' => 'c', 'created_at' => now(), 'updated_at' => now()]; }
    foreach (array_chunk($cm, 500) as $ch) { DB::table('post_comments')->insert($ch); }
    $con = [];
    foreach (range(1, 400) as $i) { $con[] = ['requester_id' => $me->id, 'addressee_id' => $ids[$i], 'status' => 'accepted', 'created_at' => now(), 'updated_at' => now()]; }
    DB::table('connections')->insert($con);

    $admin = makeUser('admin');
    $r = [];
    $this->actingAs($me);
    $r['jobs search (q=backend)'] = measure(fn () => Livewire::withQueryParams(['q' => 'backend'])->test(JobsPage::class)->html());
    $r['jobs search (country+type+sort)'] = measure(fn () => Livewire::withQueryParams(['country' => 'Egypt', 'employment_type' => 'full_time', 'sort' => 'newest'])->test(JobsPage::class)->html());
    $r['matches'] = measure(fn () => Livewire::test(Matches::class)->html());
    $r['feed'] = measure(fn () => Livewire::test(Feed::class)->html());
    $this->actingAs($admin);
    $r['admin users'] = measure(fn () => Livewire::test(AdminUsers::class)->html());
    $r['admin users (search)'] = measure(fn () => Livewire::withQueryParams(['search' => 'perf19'])->test(AdminUsers::class)->html());
    file_put_contents(getenv('PERF_OUT') ?: '/tmp/perf.json', json_encode($r, JSON_PRETTY_PRINT));
    fwrite(STDERR, "\n[perf] ".json_encode($r)."\n");
    foreach ($r as $page => $m) { expect($m['queries'])->toBeLessThanOrEqual(20, $page)->and($m['ms'])->toBeLessThan(1500, $page)->and($m['full_scans'])->not->toContain('posts'); }
});

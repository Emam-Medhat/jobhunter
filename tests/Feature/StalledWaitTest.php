<?php

use App\Livewire\Candidate\CvReview;
use App\Livewire\Candidate\Matches;
use App\Models\CvAnalysis;
use App\Support\Waiting;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

require_once __DIR__.'/Phase4MatchingTest.php';

it('stops spinning on matches when the queue never answers and offers a refresh', function () {
    Bus::fake();
    \App\Services\Matching\MatchService::$syncLimit = 0;   // force the queued path: small tables are now scored inline
    $u = makeUser(); candidateWithCv($u); mj();
    $this->actingAs($u);
    $c = Livewire::test(Matches::class);
    $c->assertSee(__('Calculating your matches...'))->assertDontSee(__('Refresh'))->assertSeeHtml('wire:poll');
    $this->travel(Waiting::AFTER_SECONDS + 5)->seconds();
    $c->call('$refresh')->assertSeeHtml('data-testid="matches-stalled"')->assertDontSee(__('Calculating your matches...'))->assertDontSeeHtml('wire:poll');
    \App\Services\Matching\MatchService::$syncLimit = 3000;
});

it('clears the waiting clock once the matches land', function () {
    expect(Waiting::stalledKey('k1', true))->toBeFalse();
    $this->travel(Waiting::AFTER_SECONDS + 5)->seconds();
    expect(Waiting::stalledKey('k1', true))->toBeTrue()->and(Waiting::stalledKey('k1', false))->toBeFalse()->and(Cache::has('k1'))->toBeFalse();
});

it('shows a stalled notice and stops polling on a queued CV analysis older than the bound', function () {
    $u = makeUser(); $cv = candidateWithCv($u);
    $a = CvAnalysis::create(['cv_id' => $cv->id, 'user_id' => $u->id, 'status' => 'queued', 'input_hash' => str_repeat('c', 64)]);
    $this->actingAs($u);
    Livewire::test(CvReview::class, ['cv' => $cv->id])->assertSeeHtml('wire:poll')->assertDontSeeHtml('analysis-stalled');
    CvAnalysis::whereKey($a->id)->update(['updated_at' => now()->subMinutes(5)]);
    Livewire::test(CvReview::class, ['cv' => $cv->id])->assertSeeHtml('analysis-stalled')->assertDontSeeHtml('wire:poll');
});

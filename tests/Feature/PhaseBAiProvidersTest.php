<?php

// NOTE: every HTTP call here is MOCKED (Http::fake). These tests prove our chain, fallback, logging and cost code only.
// They do NOT prove that OpenAI, Anthropic or Gemini work with a real key. That needs a real key and `php artisan ai:check`.

use App\Services\Ai\AiException;
use App\Services\Ai\AiManager;
use App\Services\Settings;
use App\Services\Sources\SourceCredentials;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function keys(array $which): void { foreach ($which as $p) { SourceCredentials::set(AiManager::PROVIDERS[$p], 'key', "k-$p-secret", null); } }
$ok = fn ($in = 5, $out = 6) => Http::response(['choices' => [['message' => ['content' => '{"ok":true}']]], 'usage' => ['prompt_tokens' => $in, 'completion_tokens' => $out]]);

it('chain = selected provider first, then fallbacks, only providers with a saved key', function () {
    expect(AiManager::chain())->toBe([]);
    keys(['openai', 'gemini']);
    Settings::set('ai.provider', 'anthropic'); Settings::set('ai.fallback', ['gemini', 'openai', 'gemini']);
    expect(AiManager::chain())->toBe(['gemini', 'openai'])->and(AiManager::configured())->toBeTrue();
    keys(['anthropic']);
    expect(AiManager::chain())->toBe(['anthropic', 'gemini', 'openai']);
});

it('falls back to the next provider on failure, logs every attempt without content, and estimates cost only when a price is set', function () use ($ok) {
    keys(['openai', 'gemini']);
    Settings::set('ai.provider', 'openai'); Settings::set('ai.fallback', ['gemini']);
    Settings::set('ai.price.gemini', ['in' => 0.5, 'out' => 2.0]);
    Http::fake(['api.openai.com/*' => Http::response([], 503), 'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"a":1}']]]]], 'usageMetadata' => ['promptTokenCount' => 1000, 'candidatesTokenCount' => 500]])]);
    $u = \App\Models\User::factory()->create();
    $r = AiManager::complete('cv_analysis', $u->id, 'SECRET SYSTEM PROMPT', 'PRIVATE CV TEXT');
    expect($r['provider'])->toBe('gemini')->and($r['fallback'])->toBeTrue()->and($r['json'])->toBe(['a' => 1]);
    $rows = DB::table('ai_usage_logs')->orderBy('id')->get();
    expect($rows)->toHaveCount(2)->and($rows[0]->provider)->toBe('openai')->and($rows[0]->outcome)->toBe('failed')->and($rows[0]->error_kind)->toBe('transient')->and($rows[0]->est_cost_usd)->toBeNull()
        ->and($rows[1]->outcome)->toBe('ok')->and((int) $rows[1]->fallback)->toBe(1)->and((int) $rows[1]->tokens_in)->toBe(1000)->and((float) $rows[1]->est_cost_usd)->toBe(0.0015)->and($rows[1]->user_id)->toBe($u->id);
    expect(json_encode($rows))->not->toContain('PRIVATE CV TEXT')->not->toContain('SECRET SYSTEM')->not->toContain('k-openai-secret');
});

it('with no fallback it throws the provider error; when every provider fails it prefers a retryable error', function () {
    keys(['openai', 'anthropic']);
    Settings::set('ai.provider', 'openai');
    Http::fake(['*' => Http::response([], 401)]);
    expect(fn () => AiManager::complete('x', null, 's', 'u'))->toThrow(AiException::class, 'rejected');
    Settings::set('ai.fallback', ['anthropic']);
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['api.openai.com/*' => Http::response([], 401), 'api.anthropic.com/*' => Http::response([], 429, ['Retry-After' => '17'])]);
    try { AiManager::complete('x', null, 's', 'u'); } catch (AiException $e) { expect($e->kind)->toBe('rate_limited')->and($e->retryAfter)->toBe(17); }
    expect(DB::table('ai_usage_logs')->count())->toBe(3);
});

it('not configured when no key is saved, and no usage row is written', function () {
    Settings::set('ai.provider', 'openai');
    expect(fn () => AiManager::complete('x', null, 's', 'u'))->toThrow(AiException::class, 'No AI provider')->and(DB::table('ai_usage_logs')->count())->toBe(0);
});

it('ai:check tests one named provider and logs it as "check"; a failure exits non-zero', function () use ($ok) {
    keys(['anthropic']);
    Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['text' => '{"ok": true}']], 'usage' => ['input_tokens' => 7, 'output_tokens' => 3]])]);
    $this->artisan('ai:check --provider=anthropic')->expectsOutputToContain('OK')->assertExitCode(0);
    expect(DB::table('ai_usage_logs')->where('feature', 'check')->where('provider', 'anthropic')->value('outcome'))->toBe('ok');
    Http::swap(new \Illuminate\Http\Client\Factory);
    Http::fake(['api.anthropic.com/*' => Http::response([], 500)]);
    $this->artisan('ai:check --provider=anthropic')->expectsOutputToContain('FAILED')->assertExitCode(1);
    $this->artisan('ai:check --provider=openai')->expectsOutputToContain('FAILED (not_configured)')->assertExitCode(1);
});

it('settings: staff-only fallback and price saving, check button, and keys never shown', function () {
    keys(['openai']);
    Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => '{"ok":true}']]], 'usage' => ['prompt_tokens' => 4, 'completion_tokens' => 2]])]);
    Livewire::actingAs(makeUser('candidate'))->test(\App\Livewire\Admin\SystemSettings::class)->assertForbidden();
    $c = Livewire::actingAs(makeUser('super_admin'))->test(\App\Livewire\Admin\SystemSettings::class)
        ->set('provider', 'openai')->set('fallback', ['gemini'])->set('prices.openai.in', '0.15')->set('prices.openai.out', '0.6')->call('save')->assertHasNoErrors();
    expect(Settings::get('ai.fallback'))->toBe(['gemini'])->and(AiManager::price('openai'))->toBe(['in' => 0.15, 'out' => 0.6])->and(AiManager::price('gemini'))->toBeNull();
    $c->call('check', 'openai')->assertSee('real request succeeded')->assertDontSee('k-openai-secret');
    expect(AiManager::estimateCost('openai', 1_000_000, 1_000_000))->toBe(0.75)->and(AiManager::estimateCost('gemini', 10, 10))->toBeNull();
});

it('AI usage page is staff only and shows totals, failures and "not priced"', function () {
    DB::table('ai_usage_logs')->insert([
        ['feature' => 'cv_analysis', 'provider' => 'openai', 'model' => 'm', 'outcome' => 'ok', 'error_kind' => null, 'attempt' => 1, 'fallback' => 0, 'tokens_in' => 100, 'tokens_out' => 50, 'latency_ms' => 800, 'est_cost_usd' => null, 'created_at' => now()],
        ['feature' => 'cv_analysis', 'provider' => 'openai', 'model' => 'm', 'outcome' => 'failed', 'error_kind' => 'transient', 'attempt' => 1, 'fallback' => 0, 'tokens_in' => null, 'tokens_out' => null, 'latency_ms' => 200, 'est_cost_usd' => null, 'created_at' => now()],
    ]);
    Livewire::actingAs(makeUser('candidate'))->test(\App\Livewire\Admin\AiUsage::class)->assertForbidden();
    Livewire::actingAs(makeUser('super_admin'))->test(\App\Livewire\Admin\AiUsage::class)->assertOk()->assertSee('not priced')->assertSee('Temporary error x 1')->assertSee('500 ms');
});

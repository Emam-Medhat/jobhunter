<?php

// NOTE: every AI call in this file is MOCKED (Http::fake or a fake provider). These tests prove our request building,
// parsing, validation and failure handling. They do NOT prove that OpenAI, Anthropic or Gemini accept our requests.

use App\Jobs\AnalyzeCv;
use App\Livewire\Admin\SystemSettings;
use App\Livewire\Candidate\CvReview;
use App\Models\Cv;
use App\Models\CvAnalysis;
use App\Services\Ai\AiException;
use App\Services\Ai\AiManager;
use App\Services\Ai\AiProvider;
use App\Services\Ai\AnthropicProvider;
use App\Services\Ai\GeminiProvider;
use App\Services\Ai\OpenAiProvider;
use App\Services\Cv\AnalysisService;
use App\Services\Settings;
use App\Services\Sources\SourceCredentials;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

const GOOD = ['professional_level' => 'senior', 'technical_skills' => ['PHP', 'Laravel'], 'soft_skills' => ['Leadership'], 'experience_assessment' => 'Seven years of backend work.',
    'quality_score' => 78, 'ats_score' => 85, 'ats_issues' => [], 'missing_information' => ['No LinkedIn URL'], 'recommendations' => ['Add measurable results']];

class FakeAi implements AiProvider
{
    public static int $calls = 0;
    public function __construct(private mixed $answer) {}
    public function name(): string { return 'fake'; }
    public function completeJson(string $system, string $user): array
    {
        self::$calls++;
        if ($this->answer instanceof Throwable) { throw $this->answer; }

        return ['json' => $this->answer, 'tokens_in' => 10, 'tokens_out' => 20];
    }
}
function useFake(mixed $answer): void { FakeAi::$calls = 0; AiManager::$override = fn () => new FakeAi($answer); }
function cvFor($u): Cv
{
    Storage::fake('local');
    Livewire::actingAs($u)->test(\App\Livewire\Candidate\Cvs::class)->set('file', UploadedFile::fake()->createWithContent('synthetic-cv.docx', file_get_contents(base_path('tests/fixtures/synthetic-cv.docx'))))->call('saveCv');

    return Cv::where('user_id', $u->id)->latest('id')->first();
}
afterEach(fn () => AiManager::$override = null);

it('validates a model answer and stores it as an inferred estimate', function () {
    $u = makeUser(); $cv = cvFor($u); useFake(GOOD);
    $a = AnalysisService::request($cv)->fresh();
    expect($a->status)->toBe('ok')->and($a->result['quality_score'])->toBe(78)->and($a->result['inferred'])->toBeTrue()->and($a->tokens_in)->toBe(10);
    Livewire::actingAs($u)->test(CvReview::class, ['cv' => $cv->id])->assertSee('not confirmed facts')->assertSee('78/100');
});

it('rejects malformed or out-of-range model output and stores nothing from it', function (array $bad) {
    $u = makeUser(); $cv = cvFor($u); useFake($bad);
    $a = AnalysisService::request($cv)->fresh();
    expect($a->status)->toBe('failed')->and($a->result)->toBeNull()->and($a->error)->toContain('expected format');
})->with([[['professional_level' => 'wizard'] + GOOD], [['quality_score' => 150] + GOOD], [['technical_skills' => 'PHP'] + GOOD], [[]]]);

it('does not call the AI twice for the same CV data and does not exceed the daily limit', function () {
    $u = makeUser(); $cv = cvFor($u); useFake(GOOD);
    $a1 = AnalysisService::request($cv); $a2 = AnalysisService::request($cv);
    expect($a1->id)->toBe($a2->id)->and(FakeAi::$calls)->toBe(1);
    Settings::set('ai.daily_limit_per_user', 2);
    $cv->parsed->update(['data' => array_merge($cv->parsed->data, ['summary' => 'changed 1'])]);
    AnalysisService::request($cv->fresh());
    $cv->parsed->update(['data' => array_merge($cv->parsed->data, ['summary' => 'changed 2'])]);
    expect(fn () => AnalysisService::request($cv->fresh()))->toThrow(Illuminate\Validation\ValidationException::class);
    expect(FakeAi::$calls)->toBe(2);
});

it('re-analyses after the CV data changes (results are recomputed, history is kept)', function () {
    $u = makeUser(); $cv = cvFor($u); useFake(GOOD);
    AnalysisService::request($cv);
    $cv->parsed->update(['data' => array_merge($cv->parsed->data, ['summary' => 'edited by the user'])]);
    AnalysisService::request($cv->fresh());
    expect(CvAnalysis::where('cv_id', $cv->id)->count())->toBe(2)->and(FakeAi::$calls)->toBe(2);
});

it('says so instead of failing silently when no provider is configured', function () {
    $u = makeUser(); $cv = cvFor($u);
    $a = AnalysisService::request($cv);
    expect($a->status)->toBe('not_configured')->and($a->error)->toContain('not set up');
    Livewire::actingAs($u)->test(CvReview::class, ['cv' => $cv->id])->assertSee('not set up on this server');
});

it('retries rate limits and transient errors with the provider delay, but fails permanent errors at once', function () {
    $u = makeUser(); $cv = cvFor($u);
    $a = CvAnalysis::create(['cv_id' => $cv->id, 'user_id' => $u->id, 'status' => 'queued', 'input_hash' => AnalysisService::inputHash($cv)]);
    useFake(new AiException('rate_limited', 'rate limit', 77));
    $job = new AnalyzeCv($a->id); $job->withFakeQueueInteractions(); $job->handle();
    $job->assertReleased(77);
    expect($a->fresh()->status)->toBe('queued');
    useFake(new AiException('permanent', 'rejected (401)'));
    $job2 = new AnalyzeCv($a->id); $job2->withFakeQueueInteractions(); $job2->handle();
    expect($a->fresh()->status)->toBe('failed')->and($a->fresh()->error)->toContain('401');
    $job2->assertNotReleased();
});

it('builds correct requests and parses answers for OpenAI, Anthropic and Gemini (mocked HTTP)', function () {
    foreach (['ai_openai', 'ai_anthropic', 'ai_gemini'] as $s) { SourceCredentials::set($s, 'key', 'test-key-'.$s, null); }
    $json = json_encode(GOOD);
    Http::fake([
        'api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => $json]]], 'usage' => ['prompt_tokens' => 5, 'completion_tokens' => 6]]),
        'api.anthropic.com/*' => Http::response(['content' => [['text' => "```json\n$json\n```"]], 'usage' => ['input_tokens' => 7, 'output_tokens' => 8]]),
        'generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => $json]]]]], 'usageMetadata' => ['promptTokenCount' => 9, 'candidatesTokenCount' => 1]]),
    ]);
    foreach ([new OpenAiProvider('m1'), new AnthropicProvider('m2'), new GeminiProvider('m3')] as $p) {
        $r = $p->completeJson('sys', 'user data');
        expect($r['json']['quality_score'])->toBe(78)->and($r['tokens_in'])->toBeInt();
    }
    Http::assertSent(fn ($req) => str_contains($req->url(), 'openai.com') && $req->hasHeader('Authorization', 'Bearer test-key-ai_openai') && $req['model'] === 'm1' && $req['response_format']['type'] === 'json_object');
    Http::assertSent(fn ($req) => str_contains($req->url(), 'anthropic.com') && $req->hasHeader('x-api-key', 'test-key-ai_anthropic') && $req->hasHeader('anthropic-version'));
    Http::assertSent(fn ($req) => str_contains($req->url(), 'googleapis.com') && str_contains($req->url(), 'models/m3:generateContent') && ! str_contains($req->url(), 'key=') && $req->hasHeader('x-goog-api-key', 'test-key-ai_gemini'));
});

it('maps provider failures: 429 with Retry-After, 401, 500, bad JSON, missing key (mocked HTTP)', function () {
    $p = new OpenAiProvider('m');
    expect(fn () => $p->completeJson('s', 'u'))->toThrow(AiException::class, 'not configured');
    SourceCredentials::set('ai_openai', 'key', 'sk-secret-value', null);
    $next = [200, [], []];
    Http::fake(function () use (&$next) { return Http::response($next[2], $next[0], $next[1]); });
    $kind = function (int $status, array $headers = [], $body = []) use ($p, &$next) {
        $next = [$status, $headers, $body];
        try { $p->completeJson('s', 'u'); } catch (AiException $e) { return [$e->kind, $e->retryAfter, $e->getMessage()]; }
    };
    expect($kind(429, ['Retry-After' => '42']))->toMatchArray(['rate_limited', 42])
        ->and($kind(401, [], ['error' => 'echoes sk-secret-value']))->toMatchArray(['permanent'])
        ->and($kind(503))->toMatchArray(['transient'])
        ->and($kind(200, [], ['choices' => [['message' => ['content' => 'not json at all']]]]))->toMatchArray(['invalid_output']);
    expect($kind(401, [], ['error' => 'echoes sk-secret-value'])[2])->not->toContain('sk-secret-value');
});

it('lets only staff change AI settings, stores no key there, and never shows a saved key', function () {
    SourceCredentials::set('ai_openai', 'key', 'sk-never-shown', null);
    $admin = makeUser('super_admin');
    Livewire::actingAs($admin)->test(SystemSettings::class)->set('provider', 'openai')->set('models.openai', 'gpt-test')->set('dailyLimit', 3)->call('save')->assertHasNoErrors()
        ->assertDontSee('sk-never-shown')->assertSee('saved');
    expect(Settings::get('ai.provider'))->toBe('openai')->and(AiManager::model('openai'))->toBe('gpt-test');
    expect(DB::table('app_settings')->get()->toJson())->not->toContain('sk-never-shown');
    Livewire::actingAs(makeUser())->test(SystemSettings::class)->assertForbidden();
    Livewire::actingAs($admin)->test(SystemSettings::class)->set('provider', 'evilcorp')->call('save')->assertHasErrors('provider');
});

it('keeps another user from analysing or reading someone else\'s CV analysis', function () {
    $a = makeUser(); $b = makeUser(); $cv = cvFor($a); useFake(GOOD);
    Livewire::actingAs($b)->test(CvReview::class, ['cv' => $cv->id])->assertNotFound();
    expect(FakeAi::$calls)->toBe(0);
});

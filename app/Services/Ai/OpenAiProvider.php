<?php

namespace App\Services\Ai;

class OpenAiProvider extends HttpProvider
{
    public function name(): string { return 'openai'; }
    protected function credentialKey(): string { return 'ai_openai'; }

    public function completeJson(string $system, string $user): array
    {
        $key = $this->apiKey();
        $r = $this->send(fn ($h) => $h->withToken($key)->post('https://api.openai.com/v1/chat/completions', [
            'model' => $this->model, 'response_format' => ['type' => 'json_object'], 'temperature' => 0.2,
            'messages' => [['role' => 'system', 'content' => $system], ['role' => 'user', 'content' => $user]],
        ]));

        return ['json' => self::decodeJson((string) $r->json('choices.0.message.content')), 'tokens_in' => $r->json('usage.prompt_tokens'), 'tokens_out' => $r->json('usage.completion_tokens')];
    }
}

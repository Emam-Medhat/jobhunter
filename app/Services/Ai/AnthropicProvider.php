<?php

namespace App\Services\Ai;

class AnthropicProvider extends HttpProvider
{
    public function name(): string { return 'anthropic'; }
    protected function credentialKey(): string { return 'ai_anthropic'; }

    public function completeJson(string $system, string $user): array
    {
        $key = $this->apiKey();
        $r = $this->send(fn ($h) => $h->withHeaders(['x-api-key' => $key, 'anthropic-version' => '2023-06-01'])->post('https://api.anthropic.com/v1/messages', [
            'model' => $this->model, 'max_tokens' => 2000, 'temperature' => 0.2, 'system' => $system.' Reply with one JSON object only.',
            'messages' => [['role' => 'user', 'content' => $user]],
        ]));

        return ['json' => self::decodeJson((string) $r->json('content.0.text')), 'tokens_in' => $r->json('usage.input_tokens'), 'tokens_out' => $r->json('usage.output_tokens')];
    }
}

<?php

namespace App\Services\Ai;

class GeminiProvider extends HttpProvider
{
    public function name(): string { return 'gemini'; }
    protected function credentialKey(): string { return 'ai_gemini'; }

    public function completeJson(string $system, string $user): array
    {
        $key = $this->apiKey();
        $url = 'https://generativelanguage.googleapis.com/v1beta/models/'.rawurlencode($this->model).':generateContent';
        $r = $this->send(fn ($h) => $h->withHeaders(['x-goog-api-key' => $key])->post($url, [
            'systemInstruction' => ['parts' => [['text' => $system]]],
            'contents' => [['role' => 'user', 'parts' => [['text' => $user]]]],
            'generationConfig' => ['responseMimeType' => 'application/json', 'temperature' => 0.2],
        ]));

        return ['json' => self::decodeJson((string) $r->json('candidates.0.content.parts.0.text')), 'tokens_in' => $r->json('usageMetadata.promptTokenCount'), 'tokens_out' => $r->json('usageMetadata.candidatesTokenCount')];
    }
}

<?php

namespace App\Services\Ai;

use App\Services\Sources\SourceCredentials;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Shared HTTP handling for the three hosted providers: timeouts, 429 + Retry-After, error classes. */
abstract class HttpProvider implements AiProvider
{
    public function __construct(protected string $model) {}

    abstract protected function credentialKey(): string;

    protected function apiKey(): string
    {
        $k = SourceCredentials::get($this->credentialKey(), 'key');
        if (! $k) { throw new AiException('not_configured', $this->name().' is not configured on the server.'); }

        return $k;
    }

    protected function send(callable $request): Response
    {
        try {
            $r = $request(Http::timeout(60)->connectTimeout(10)->acceptJson());
        } catch (ConnectionException) {
            throw new AiException('transient', 'Could not reach '.$this->name().'.');
        }
        if ($r->status() === 429) {
            throw new AiException('rate_limited', $this->name().' rate limit reached.', max(1, min(3600, (int) $r->header('Retry-After') ?: 60)));
        }
        if ($r->serverError()) { throw new AiException('transient', $this->name().' returned a server error ('.$r->status().').'); }
        if ($r->failed()) { throw new AiException('permanent', $this->name().' rejected the request ('.$r->status().').'); }   // body not included: may echo input

        return $r;
    }

    protected static function decodeJson(string $text): array
    {
        $text = trim($text);
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text);
        $j = json_decode($text, true);
        if (! is_array($j)) { throw new AiException('invalid_output', 'The model did not return valid JSON.'); }

        return $j;
    }
}

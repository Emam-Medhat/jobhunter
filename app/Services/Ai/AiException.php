<?php

namespace App\Services\Ai;

/** kind: not_configured | rate_limited | transient | permanent | invalid_output. Messages never contain prompts, CV text or keys. */
class AiException extends \RuntimeException
{
    public function __construct(public readonly string $kind, string $message, public readonly ?int $retryAfter = null)
    {
        parent::__construct($message);
    }

    public function retryable(): bool { return in_array($this->kind, ['rate_limited', 'transient'], true); }
}

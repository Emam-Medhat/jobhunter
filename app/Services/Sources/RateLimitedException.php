<?php

namespace App\Services\Sources;

class RateLimitedException extends \RuntimeException
{
    public function __construct(public readonly ?int $retryAfterSeconds, string $url = '')
    {
        parent::__construct('HTTP 429 from '.parse_url($url, PHP_URL_HOST).($retryAfterSeconds ? ", Retry-After {$retryAfterSeconds}s" : ', no Retry-After header'));
    }
}

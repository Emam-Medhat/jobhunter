<?php

namespace App\Services\Sources;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

class SourceHttp
{
    /** GET with retry on connection errors and 5xx only. 429 is never retried: it raises RateLimitedException. */
    public static function get(string $url, array $query = [], array $headers = []): Response
    {
        $res = Http::acceptJson()->withUserAgent('GlobalJobHunter/0.1')->withHeaders($headers)->timeout(30)
            ->retry(3, 2000, fn ($e, $req) => ! ($e instanceof \Illuminate\Http\Client\RequestException && in_array($e->response->status(), [429, 400, 401, 403, 404], true)), throw: false)
            ->get($url, $query);
        if ($res->status() === 429) {
            throw new RateLimitedException(self::retryAfter($res->header('Retry-After')), $url);
        }

        return $res->throw();
    }

    /** POST JSON with the same 429 and retry rules as get(). */
    public static function postJson(string $url, array $body): Response
    {
        $res = Http::acceptJson()->asJson()->withUserAgent('GlobalJobHunter/0.1')->timeout(30)
            ->retry(3, 2000, fn ($e, $req) => ! ($e instanceof \Illuminate\Http\Client\RequestException && in_array($e->response->status(), [429, 400, 401, 403, 404], true)), throw: false)
            ->post($url, $body);
        if ($res->status() === 429) {
            throw new RateLimitedException(self::retryAfter($res->header('Retry-After')), $url);
        }

        return $res->throw();
    }

    /** Retry-After is either delta-seconds or an HTTP date. */
    public static function retryAfter(?string $h): ?int
    {
        if ($h === null || $h === '') {
            return null;
        }
        if (ctype_digit(trim($h))) {
            return (int) $h;
        }
        $t = strtotime($h);

        return $t ? max(0, $t - time()) : null;
    }
}

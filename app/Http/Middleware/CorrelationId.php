<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CorrelationId
{
    public function handle(Request $request, Closure $next)
    {
        $id = $request->headers->get('X-Correlation-ID');
        $id = ($id && preg_match('/^[A-Za-z0-9\-]{8,64}$/', $id)) ? $id : (string) Str::uuid();
        $request->attributes->set('correlation_id', $id);
        Log::shareContext(['correlation_id' => $id]);

        $response = $next($request);
        $response->headers->set('X-Correlation-ID', $id);

        return $response;
    }
}

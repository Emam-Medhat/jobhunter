<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /** Keys that must never be written to audit metadata. */
    private const FORBIDDEN = ['password', 'token', 'secret', 'cv', 'two_factor_secret'];

    public static function log(string $action, ?Model $subject = null, array $metadata = []): AuditLog
    {
        $metadata = array_filter($metadata, fn ($k) => ! collect(self::FORBIDDEN)->contains(fn ($f) => str_contains(strtolower((string) $k), $f)), ARRAY_FILTER_USE_KEY);

        return AuditLog::create([
            'actor_id' => Auth::id(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'metadata' => $metadata ?: null,
            'ip_address' => request()?->ip(),
            'correlation_id' => request()?->attributes->get('correlation_id'),
        ]);
    }
}

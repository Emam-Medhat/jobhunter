<?php

namespace App\Services\Admin;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The only way staff get to a candidate's personal data. One account at a time, a written reason every time, and one audit row
 * (who = actor, what = the sections shown, why = the reason) written BEFORE the data is read. Nothing here lists or exports many users.
 */
class StaffDataAccess
{
    public const SECTIONS = ['contact', 'profile', 'applications', 'posts'];
    public const MAX_PER_HOUR = 20;   // unlocks per staff member, so a script cannot walk through accounts

    public static function tooMany(User $actor): bool
    {
        return RateLimiter::tooManyAttempts('staff-data:'.$actor->id, self::MAX_PER_HOUR);
    }

    public static function unlock(User $actor, User $target, string $reason, ?string $ticket = null): AuditLog
    {
        abort_unless($actor->can('viewAny', User::class), 403);
        RateLimiter::hit('staff-data:'.$actor->id, 3600);

        $reason = trim($reason);
        $ticket = trim((string) $ticket);
        $row = AuditLogger::log('admin.user_data_viewed', $target, ['reason' => $reason, 'sections' => self::SECTIONS, 'target_user_id' => $target->id] + ($ticket !== '' ? ['ticket' => $ticket] : []));
        $target->notify(new \App\Notifications\StaffViewedYourData(self::SECTIONS, $reason));   // the owner is told what was opened and why, never by whom

        return $row;
    }

    /** "mariam@example.test" -> "m*****@example.test" (the list shows this; the full address is a personal-data view). */
    public static function maskEmail(?string $email): string
    {
        if (! $email || ! str_contains($email, '@')) { return '—'; }
        [$local, $domain] = explode('@', $email, 2);

        return mb_substr($local, 0, 1).str_repeat('*', max(1, min(5, mb_strlen($local) - 1))).'@'.$domain;
    }
}

<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\LoginOtpCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * One-time sign-in codes.
 *
 * Email delivery is real: the code goes out through the configured mailer. SMS is wired as a channel but has no
 * provider configured, so issuing an SMS code refuses instead of pretending a message was sent.
 */
class OtpService
{
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_SMS = 'sms';

    public const TTL_MINUTES = 10;
    public const MAX_ATTEMPTS = 5;

    public static function smsConfigured(): bool
    {
        return filled(config('services.sms.key'));
    }

    /** @return array{ok:bool,code:?string,message:string} */
    public static function issue(User $user, string $purpose = 'login', string $channel = self::CHANNEL_EMAIL): array
    {
        if ($channel === self::CHANNEL_SMS && ! self::smsConfigured()) {
            return ['ok' => false, 'code' => null, 'message' => 'No SMS provider is configured, so no code was sent.'];
        }

        $code = (string) random_int(100000, 999999);

        // One live code per user and purpose: issuing a new one retires the old.
        DB::table('otp_codes')->where('user_id', $user->id)->where('purpose', $purpose)->whereNull('consumed_at')->delete();

        DB::table('otp_codes')->insert([
            'user_id' => $user->id,
            'purpose' => $purpose,
            'channel' => $channel,
            'code_hash' => Hash::make($code),
            'expires_at' => now()->addMinutes(self::TTL_MINUTES),
            'attempts' => 0,
            'ip' => request()->ip(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($channel === self::CHANNEL_EMAIL) {
            $user->notify(new LoginOtpCode($code, self::TTL_MINUTES));
        }

        return ['ok' => true, 'code' => $code, 'message' => 'Code sent.'];
    }

    /** @return array{ok:bool,message:string} */
    public static function verify(User $user, string $code, string $purpose = 'login'): array
    {
        $row = DB::table('otp_codes')
            ->where('user_id', $user->id)->where('purpose', $purpose)->whereNull('consumed_at')
            ->orderByDesc('id')->first();

        if (! $row) {
            return ['ok' => false, 'message' => 'No code is waiting. Request a new one.'];
        }
        if (now()->greaterThan($row->expires_at)) {
            return ['ok' => false, 'message' => 'That code has expired. Request a new one.'];
        }
        if ($row->attempts >= self::MAX_ATTEMPTS) {
            return ['ok' => false, 'message' => 'Too many wrong attempts. Request a new code.'];
        }
        if (! Hash::check($code, $row->code_hash)) {
            DB::table('otp_codes')->where('id', $row->id)->increment('attempts');

            return ['ok' => false, 'message' => 'That code is not right.'];
        }

        DB::table('otp_codes')->where('id', $row->id)->update(['consumed_at' => now(), 'updated_at' => now()]);

        return ['ok' => true, 'message' => 'Verified.'];
    }

    public static function purgeExpired(): int
    {
        return DB::table('otp_codes')->where('expires_at', '<', now()->subDay())->delete();
    }

    public static function maskEmail(string $email): string
    {
        [$name, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $keep = max(1, min(2, strlen($name)));

        return Str::substr($name, 0, $keep).str_repeat('*', max(1, strlen($name) - $keep)).($domain ? '@'.$domain : '');
    }
}

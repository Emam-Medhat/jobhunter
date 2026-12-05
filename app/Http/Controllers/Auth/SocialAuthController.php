<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use App\Services\Auth\OtpService;
use App\Services\Auth\SocialLoginException;
use App\Services\Auth\SocialLoginService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Throwable;

/**
 * Sign-in with Google, LinkedIn or GitHub.
 *
 * Nothing here may answer with a 500: a provider outage, a wrong secret, a state mismatch or a
 * person pressing Cancel all end on the sign-in page with one plain sentence. The password form is
 * untouched and still works when every provider is switched off.
 */
class SocialAuthController extends Controller
{
    public function __construct(private readonly SocialLoginService $social) {}

    /** Sends the browser to the provider. */
    public function redirect(string $provider)
    {
        $spec = $this->spec($provider);

        if (! static::configured($spec['driver'])) {
            return redirect()->route('login')->with('social_error', __('This sign-in option is not available right now.'));
        }

        return Socialite::driver($spec['driver'])->scopes($spec['scopes'])->redirect();
    }

    /** Handles the provider's answer: the code, or an error when the person cancelled. */
    public function callback(Request $request, string $provider)
    {
        $spec = $this->spec($provider);

        if (! static::configured($spec['driver'])) {
            return redirect()->route('login')->with('social_error', __('This sign-in option is not available right now.'));
        }

        if ($request->filled('error')) {
            Log::info('social sign-in returned an error', [
                'provider' => $provider,
                'error' => (string) $request->query('error'),
            ]);

            return redirect()->route('login')->with('social_error', __('Sign-in was cancelled.'));
        }

        try {
            $socialUser = Socialite::driver($spec['driver'])->user();
        } catch (InvalidStateException $e) {
            // The session that started the sign-in is gone or the answer was not the one we asked
            // for. Both mean: start again, never continue.
            Log::warning('social sign-in state did not match', ['provider' => $provider]);

            return redirect()->route('login')->with('social_error', __('The sign-in link expired. Try again.'));
        } catch (Throwable $e) {
            Log::warning('social sign-in failed', [
                'provider' => $provider,
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            return redirect()->route('login')->with('social_error', __('Sign-in could not be completed. Try again.'));
        }

        try {
            $result = $this->social->resolve($provider, $socialUser);
        } catch (SocialLoginException $e) {
            Log::info('social sign-in refused', ['provider' => $provider, 'reason' => $e->reason]);

            return redirect()->route('login')->with('social_error', $e->getMessage());
        }

        $user = $result['user'];

        if ($user->isSuspended()) {
            $message = __('This account is suspended.');
            if (filled($user->suspended_reason)) {
                $message .= ' '.$user->suspended_reason;
            }

            return redirect()->route('login')->with('social_error', $message);
        }

        // A second factor is a property of the account, not of the way it was reached: the same
        // challenge the password form uses stands between the provider's answer and the session.
        if ($user->login_otp_enabled) {
            $issued = OtpService::issue($user, 'login');
            if (! $issued['ok']) {
                return redirect()->route('login')->with('social_error', $issued['message']);
            }

            $request->session()->put([
                'otp.user_id' => $user->id,
                'otp.remember' => false,
                'otp.expires' => now()->addMinutes(10)->timestamp,
            ]);

            return redirect()->route('otp.challenge');
        }

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put([
                'two_factor.user_id' => $user->id,
                'two_factor.remember' => false,
                'two_factor.expires' => now()->addMinutes(10)->timestamp,
            ]);

            return redirect()->route('two-factor.challenge');
        }

        Auth::login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        AuditLogger::log('auth.social_login', $user, [
            'provider' => $provider,
            'created' => $result['created'],
            'linked' => $result['linked'],
            'email_claim' => $result['email_claim'],
        ]);

        return redirect()->intended(route('dashboard'));
    }

    /** A provider with no credentials must not produce a broken redirect, so it is checked first. */
    public static function configured(string $driver): bool
    {
        return $driver !== ''
            && filled(config('services.'.$driver.'.client_id'))
            && filled(config('services.'.$driver.'.client_secret'));
    }

    /** @return array{driver: string, label: string, scopes: array<int, string>} */
    private function spec(string $provider): array
    {
        $spec = config('oauth.providers.'.$provider);
        abort_unless(is_array($spec) && isset($spec['driver'], $spec['label'], $spec['scopes']), 404);

        return $spec;
    }
}

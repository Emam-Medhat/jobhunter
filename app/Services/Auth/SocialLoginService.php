<?php

namespace App\Services\Auth;

use App\Models\CandidateProfile;
use App\Models\OAuthAccount;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Socialite\Contracts\User as SocialiteUser;

/**
 * Turns a provider's answer into one of three outcomes: an account already linked to that identity,
 * an existing account found by verified email, or a new candidate account.
 *
 * The rule that makes linking safe: a provider identity is matched first, and an email is only used
 * to find an existing account when the provider says the address is verified. An address the
 * provider will not vouch for never touches an account that already exists.
 */
class SocialLoginService
{
    /**
     * @return array{user: User, created: bool, linked: bool, email_claim: mixed}
     *
     * @throws SocialLoginException when the sign-in cannot continue
     */
    public function resolve(string $provider, SocialiteUser $socialUser): array
    {
        $providerUserId = trim((string) $socialUser->getId());
        if ($providerUserId === '') {
            throw new SocialLoginException(__('The provider did not return an account id.'), 'no-provider-id');
        }

        [$email, $emailClaim] = $this->verifiedEmail($socialUser);

        // 1. This identity has signed in before: it decides the account, not the email it sends now.
        $link = OAuthAccount::query()
            ->where('provider', $provider)
            ->where('provider_user_id', $providerUserId)
            ->first();

        if ($link) {
            $user = User::withTrashed()->find($link->user_id);
            if (! $user || $user->trashed()) {
                throw new SocialLoginException(__('This account was deleted.'), 'deleted');
            }

            $link->forceFill(array_filter([
                'email' => $email,
                'name' => $this->displayName($socialUser),
                'avatar_url' => $socialUser->getAvatar(),
                'last_login_at' => now(),
            ], fn ($value) => $value !== null && $value !== ''))->save();

            return ['user' => $user, 'created' => false, 'linked' => false, 'email_claim' => $emailClaim];
        }

        // 2. No identity match: only a verified address may find an existing account.
        if ($email === null) {
            throw new SocialLoginException(
                __('That provider did not share a verified email address, so we cannot sign you in.'),
                'unverified-email'
            );
        }

        $user = User::withTrashed()->whereRaw('lower(email) = ?', [$email])->first();

        if ($user && $user->trashed()) {
            throw new SocialLoginException(__('This account was deleted.'), 'deleted');
        }

        if ($user) {
            // The provider proved the address, so an account still waiting on its verification mail
            // is verified now.
            if ($user->email_verified_at === null) {
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $this->link($user, $provider, $providerUserId, $socialUser, $email);
            AuditLogger::log('auth.social_linked', $user, ['provider' => $provider, 'email_claim' => $emailClaim]);

            return ['user' => $user, 'created' => false, 'linked' => true, 'email_claim' => $emailClaim];
        }

        // 3. Nobody here yet: a new candidate account, already verified because the provider said so.
        return [
            'user' => $this->create($provider, $providerUserId, $socialUser, $email),
            'created' => true,
            'linked' => false,
            'email_claim' => $emailClaim,
        ];
    }

    /**
     * The address the provider vouches for, and the claim it arrived with.
     *
     * Google sends email_verified, LinkedIn sends it when it has one, and GitHub sends no claim at
     * all because Socialite only reads a primary address that is already verified. An explicit
     * "false" is refused; a missing claim is accepted, and the claim is recorded on the audit line
     * so the difference stays visible.
     *
     * @return array{0: ?string, 1: mixed}
     */
    private function verifiedEmail(SocialiteUser $socialUser): array
    {
        $claim = ($socialUser->getRaw() ?? [])['email_verified'] ?? null;
        $email = $socialUser->getEmail();

        if (! is_string($email) || trim($email) === '' || ! filter_var(trim($email), FILTER_VALIDATE_EMAIL)) {
            return [null, $claim];
        }

        if ($claim === false || $claim === 'false' || $claim === 0 || $claim === '0') {
            return [null, $claim];
        }

        return [Str::lower(trim($email)), $claim];
    }

    private function create(string $provider, string $providerUserId, SocialiteUser $socialUser, string $email): User
    {
        $name = $this->displayName($socialUser) ?: Str::before($email, '@');

        try {
            $user = DB::transaction(function () use ($provider, $providerUserId, $socialUser, $email, $name) {
                // users.password is NOT NULL: a social account gets a long random password it never
                // shows. Nothing can be typed against it, and a password can be set later from
                // the security settings if the person wants one.
                $user = User::create(['name' => $name, 'email' => $email, 'password' => Str::random(40)]);
                $user->forceFill(['email_verified_at' => now()])->save();
                $user->assignRole(User::ROLE_CANDIDATE);
                $user->profile()->create([]);
                CandidateProfile::create(['user_id' => $user->id, 'full_name' => $name, 'email' => $email]);
                $this->link($user, $provider, $providerUserId, $socialUser, $email);

                return $user;
            });
        } catch (QueryException $e) {
            // Two callbacks for the same new address at the same moment: the second one signs in to
            // the account the first one made instead of failing.
            if ((int) $e->getCode() !== 23000) {
                throw $e;
            }

            $user = User::query()->whereRaw('lower(email) = ?', [$email])->first();
            if (! $user) {
                throw $e;
            }
            $this->link($user, $provider, $providerUserId, $socialUser, $email);
            AuditLogger::log('auth.social_linked', $user, ['provider' => $provider]);

            return $user;
        }

        event(new Registered($user));
        AuditLogger::log('user.registered', $user, ['provider' => $provider]);

        return $user;
    }

    private function link(User $user, string $provider, string $providerUserId, SocialiteUser $socialUser, ?string $email): OAuthAccount
    {
        $attributes = [
            'email' => $email,
            'name' => $this->displayName($socialUser),
            'avatar_url' => $socialUser->getAvatar(),
            'last_login_at' => now(),
        ];

        $existing = OAuthAccount::query()
            ->where('user_id', $user->id)
            ->where('provider', $provider)
            ->first();

        if ($existing) {
            // Same person, new identity at the provider (a re-created account): keep one row per
            // provider per user, which the unique index requires.
            $existing->forceFill(array_merge($attributes, ['provider_user_id' => $providerUserId]))->save();

            return $existing;
        }

        return OAuthAccount::create(array_merge($attributes, [
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_user_id' => $providerUserId,
            'linked_at' => now(),
        ]));
    }

    private function displayName(SocialiteUser $socialUser): ?string
    {
        $name = $socialUser->getName() ?: $socialUser->getNickname();
        if (! is_string($name)) {
            return null;
        }

        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        return $name === '' ? null : Str::limit($name, 120, '');
    }
}

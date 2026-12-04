<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Spatie\Permission\Traits\HasRoles;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, HasRoles, SoftDeletes, HasApiTokens;

    public const ROLE_CANDIDATE = 'candidate';
    public const ROLE_ADMIN = 'admin';
    public const ROLE_SUPER_ADMIN = 'super_admin';

    protected $attributes = ['status' => 'active'];

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'profile_public' => 'boolean',
        ];
    }

    public function profile(): HasOne
    {
        return $this->hasOne(UserProfile::class);
    }

    /**
     * The public profile slug. Generated on first use and then stable, so a shared link keeps working.
     * Stored on users, which is guarded, so writes go through forceFill.
     */
    public function ensureProfileSlug(): string
    {
        if (filled($this->profile_slug)) {
            return $this->profile_slug;
        }

        $base = Str::limit(Str::slug((string) $this->name), 48, '') ?: 'candidate';
        $slug = $base;
        $n = 1;

        // Two users can share a name: keep trying until the slug is free.
        while (static::withTrashed()->where('profile_slug', $slug)->exists()) {
            $slug = $base.'-'.(++$n);
        }

        try {
            $this->forceFill(['profile_slug' => $slug])->save();
        } catch (\Illuminate\Database\QueryException $e) {
            // Lost a race against another request for the same slug: fall back to a random suffix.
            if ((int) $e->getCode() !== 23000) {
                throw $e;
            }
            $slug = $base.'-'.Str::lower(Str::random(6));
            $this->forceFill(['profile_slug' => $slug])->save();
        }

        return $slug;
    }

    public function profileIsPublic(): bool
    {
        return (bool) $this->profile_public && filled($this->profile_slug);
    }

    public function candidateProfile(): HasOne
    {
        return $this->hasOne(CandidateProfile::class);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole([self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN]);
    }
}

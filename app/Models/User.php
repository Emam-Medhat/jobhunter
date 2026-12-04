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
            'jobs_last_visit_at' => 'datetime',
            'jobs_prev_visit_at' => 'datetime',
            'suspended_at' => 'datetime',
            'password' => 'hashed',
            'two_factor_secret' => 'encrypted',
            'profile_public' => 'boolean',
            'login_otp_enabled' => 'boolean',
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

    public function applications(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Application::class)->latest('id');
    }

    public function posts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Post::class)->latest();
    }

    public function sentConnections() { return $this->hasMany(Connection::class, 'requester_id'); }
    public function receivedConnections() { return $this->hasMany(Connection::class, 'addressee_id'); }
    public function following() { return $this->hasMany(Follow::class, 'follower_id'); }
    public function followers() { return $this->hasMany(Follow::class, 'following_id'); }

    /** Ids of accepted connections, either direction. */
    public function connectionIds(): array
    {
        return Connection::idsFor((int) $this->id);
    }

    public function isConnectedTo(int $userId): bool
    {
        return Connection::areConnected((int) $this->id, $userId);
    }

    public function follows(int $userId): bool
    {
        return Follow::where('follower_id', $this->id)->where('following_id', $userId)->exists();
    }

    /** The name to show for a person: their profile name when they have one, else the account name. */
    public function displayName(): string
    {
        return (string) ($this->candidateProfile?->full_name ?: $this->name);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    public function isSuspended(): bool
    {
        return $this->status !== 'active';
    }

    /**
     * The one place a suspension is written. A reason is required, and the decision is audited
     * with the same text so the audit trail and the account agree.
     */
    public function suspend(User $admin, string $reason): void
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw new \InvalidArgumentException('A suspension needs a reason.');
        }

        $this->forceFill([
            'status' => 'suspended',
            'suspended_at' => now(),
            'suspended_reason' => $reason,
            'suspended_by' => $admin->id,
        ])->save();

        \App\Services\AuditLogger::log('admin.user_suspended', $this, ['reason' => $reason, 'by' => $admin->id]);
    }

    /** Clearing a suspension keeps the reason in the audit trail, not on the account. */
    public function reinstate(User $admin, ?string $note = null): void
    {
        $was = $this->suspended_reason;

        $this->forceFill([
            'status' => 'active',
            'suspended_at' => null,
            'suspended_reason' => null,
            'suspended_by' => null,
        ])->save();

        \App\Services\AuditLogger::log('admin.user_reinstated', $this, array_filter(['note' => $note, 'was' => $was, 'by' => $admin->id]));
    }

    public function suspendedBy(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class, 'suspended_by');
    }

    /** Notification kinds that belong to each preference category. */
    public const NOTIFICATION_CATEGORIES = [
        'saved_search_matches' => ['saved_search_matches', 'saved_search_alert'],
        'followup_reminders' => ['followup_due', 'interview_soon'],
        'social_activity' => ['post_activity', 'connection_activity'],
    ];

    /** Notifications minus the categories this user switched off (the list and the bell badge both read this). */
    public function visibleNotifications()
    {
        $p = \App\Models\NotificationPreference::where('user_id', $this->id)->first();
        $hidden = [];
        foreach (self::NOTIFICATION_CATEGORIES as $col => $kinds) {
            if ($p && ! $p->$col) { $hidden = array_merge($hidden, $kinds); }
        }
        $q = $this->notifications();
        if ($hidden) {
            $q->whereRaw("COALESCE(JSON_UNQUOTE(JSON_EXTRACT(`data`, '$.kind')), '') NOT IN (".implode(',', array_fill(0, count($hidden), '?')).')', $hidden);
        }

        return $q;
    }

    public function visibleUnreadCount(): int
    {
        return $this->visibleNotifications()->whereNull('read_at')->count();
    }

    public function isStaff(): bool
    {
        return $this->hasAnyRole([self::ROLE_ADMIN, self::ROLE_SUPER_ADMIN]);
    }
}

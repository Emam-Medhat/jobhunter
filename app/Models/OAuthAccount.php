<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A third-party identity that can sign a user in. Tokens are never stored here: sign-in reads the
 * profile once, at the callback, and keeps only what the account needs to show.
 */
class OAuthAccount extends Model
{
    protected $table = 'oauth_accounts';

    protected $fillable = [
        'user_id', 'provider', 'provider_user_id', 'email', 'name', 'avatar_url',
        'linked_at', 'last_login_at',
    ];

    protected function casts(): array
    {
        return [
            'linked_at' => 'datetime',
            'last_login_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

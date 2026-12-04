<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Post extends Model
{
    public const PUBLIC = 'public';
    public const CONNECTIONS = 'connections';

    protected $fillable = ['user_id', 'company_id', 'body', 'visibility'];

    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    public function company(): BelongsTo { return $this->belongsTo(Company::class); }

    /** Company posts are public by definition and are read on the company page, not in the personal feed. */
    public function scopeCompanyPosts($q) { return $q->whereNotNull('company_id'); }
    public function comments(): HasMany { return $this->hasMany(PostComment::class)->orderBy('created_at'); }
    public function reactions(): HasMany { return $this->hasMany(PostReaction::class); }
    public function media(): HasMany { return $this->hasMany(PostMedia::class)->orderBy('position'); }

    /** A post is visible to its author, to any signed-in user when public, and to connections otherwise. */
    public function visibleTo(?User $viewer): bool
    {
        if (! $viewer) {
            return false;
        }
        if ((int) $viewer->id === (int) $this->user_id) {
            return true;
        }
        // A block hides both people from each other, whichever direction it was set.
        if (UserBlock::between((int) $viewer->id, (int) $this->user_id)) {
            return false;
        }
        if ($this->visibility === self::PUBLIC) {
            return true;
        }

        return Connection::areConnected((int) $viewer->id, (int) $this->user_id);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostMedia extends Model
{
    protected $table = 'post_media';
    protected $guarded = [];

    public function post(): BelongsTo { return $this->belongsTo(Post::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }

    /** Root-relative on purpose: the URL stays correct whatever host or port the app is served from. */
    public function url(): ?string
    {
        return '/storage/'.ltrim($this->path, '/');
    }
}

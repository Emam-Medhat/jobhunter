<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentReport extends Model
{
    protected $guarded = [];

    protected function casts(): array { return ['handled_at' => 'datetime']; }

    public function reporter(): BelongsTo { return $this->belongsTo(User::class, 'reporter_id'); }
    public function handler(): BelongsTo { return $this->belongsTo(User::class, 'handled_by'); }

    /** The reported row, or null when it has already been deleted. */
    public function target(): ?Model
    {
        return match ($this->type) {
            'post' => Post::find($this->target_id),
            'comment' => PostComment::find($this->target_id),
            'message' => Message::find($this->target_id),
            default => null,
        };
    }
}

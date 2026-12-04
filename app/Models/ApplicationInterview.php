<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Phase P1: one interview the user recorded for an application. Nothing here contacts an employer. */
class ApplicationInterview extends Model
{
    public const KINDS = ['phone' => 'Phone', 'video' => 'Video call', 'onsite' => 'On site', 'take_home' => 'Take-home task'];
    public const OUTCOMES = ['pending' => 'Pending', 'passed' => 'Passed', 'failed' => 'Failed', 'cancelled' => 'Cancelled'];

    protected $guarded = [];

    protected function casts(): array { return ['scheduled_at' => 'datetime']; }

    public function application(): BelongsTo { return $this->belongsTo(Application::class); }
    public function user(): BelongsTo { return $this->belongsTo(User::class); }
}

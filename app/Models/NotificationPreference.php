<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NotificationPreference extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['followup_reminders' => 'bool', 'social_activity' => 'bool', 'saved_search_matches' => 'bool', 'channel_database' => 'bool', 'channel_email' => 'bool', 'digest_last_sent_at' => 'datetime'];
    }

    /** The user's preferences, creating the defaults on first use. */
    public static function for(User $user): self
    {
        $p = self::firstOrCreate(['user_id' => $user->id]);
        if ($p->wasRecentlyCreated) { $p->refresh(); }   // load the column defaults

        return $p;
    }
}

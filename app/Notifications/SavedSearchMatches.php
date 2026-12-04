<?php

namespace App\Notifications;

use App\Models\NotificationPreference;
use App\Models\SavedSearch;
use Illuminate\Notifications\Notification;

/** One in-app notice per saved search after an import run touched jobs that match it. Never email. */
class SavedSearchMatches extends Notification
{
    public function __construct(public SavedSearch $search, public int $count) {}

    public function via(object $n): array
    {
        $p = NotificationPreference::for($n);

        return ($p->channel_database && $p->saved_search_matches) ? ['database'] : [];
    }

    public function toArray(object $n): array
    {
        return ['kind' => 'saved_search_matches', 'saved_search_id' => $this->search->id, 'name' => $this->search->name, 'count' => $this->count, 'url' => $this->search->url()];
    }
}

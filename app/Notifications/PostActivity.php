<?php

namespace App\Notifications;

use App\Models\NotificationPreference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Phase N1: someone liked or commented on a post you wrote. In-app only; nothing is emailed. */
class PostActivity extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'like'|'comment' $action */
    public function __construct(public string $actorName, public string $action, public string $excerpt, public string $url) {}

    public function via(object $n): array
    {
        $p = NotificationPreference::for($n);

        return ($p->channel_database && $p->social_activity) ? ['database'] : [];
    }

    public function toArray(object $n): array
    {
        return [
            'kind' => 'post_activity',
            'actor' => $this->actorName,
            'action' => $this->action,
            'excerpt' => $this->excerpt,
            'url' => $this->url,
        ];
    }
}

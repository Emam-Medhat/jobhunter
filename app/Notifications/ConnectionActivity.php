<?php

namespace App\Notifications;

use App\Models\NotificationPreference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Phase N1: a connection request, or a request you sent being accepted. In-app only. */
class ConnectionActivity extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'request'|'accepted' $action */
    public function __construct(public string $actorName, public string $action) {}

    public function via(object $n): array
    {
        $p = NotificationPreference::for($n);

        return ($p->channel_database && $p->social_activity) ? ['database'] : [];
    }

    public function toArray(object $n): array
    {
        return [
            'kind' => 'connection_activity',
            'actor' => $this->actorName,
            'action' => $this->action,
            'url' => url('/connections'),
        ];
    }
}

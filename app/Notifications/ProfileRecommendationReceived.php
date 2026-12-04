<?php

namespace App\Notifications;

use App\Models\NotificationPreference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Someone wrote a recommendation about the user. It stays private until the user accepts it. */
class ProfileRecommendationReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public string $authorName, public string $excerpt) {}

    public function via(object $n): array
    {
        $p = NotificationPreference::for($n);
        $c = [];
        if ($p->channel_database) { $c[] = 'database'; }
        if ($p->channel_email) { $c[] = 'mail'; }

        return $c;
    }

    public function toMail(object $n): MailMessage
    {
        return (new MailMessage)
            ->subject($this->authorName.' wrote you a recommendation')
            ->line($this->excerpt)
            ->action('Review it on your profile', url('/profile'));
    }

    public function toArray(object $n): array
    {
        return ['kind' => 'profile_recommendation', 'actor' => $this->authorName, 'excerpt' => $this->excerpt, 'url' => '/profile'];
    }
}

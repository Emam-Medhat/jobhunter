<?php

namespace App\Notifications;

use App\Models\NotificationPreference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class FollowUpDue extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, array{title:string,company:string,next_action:string,due:string}> $items */
    public function __construct(public array $items, public array $stale = []) {}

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
        $m = (new MailMessage)->subject('Application follow-ups due')->line('These follow-ups in your application tracker are due today or overdue:');
        foreach ($this->items as $i) { $m->line("- {$i['title']} at {$i['company']}: {$i['next_action']} (due {$i['due']})"); }
        if ($this->stale) {
            $m->line('Waiting with no follow-up scheduled:');
            foreach ($this->stale as $i) { $m->line("- {$i['title']} at {$i['company']} ({$i['stage']}, {$i['days']} days)"); }
        }
        $m->action('Open your applications', url('/applications'));

        return $m;
    }

    public function toArray(object $n): array
    {
        return ['kind' => 'followup_due', 'count' => count($this->items), 'items' => $this->items, 'stale' => $this->stale];
    }
}

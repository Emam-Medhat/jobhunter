<?php

namespace App\Notifications;

use App\Models\NotificationPreference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Tells the user an interview they recorded is coming up. It reminds; it does not confirm anything with the employer. */
class InterviewSoon extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, array{title:string,company:string,when:string,type:string,where:string}> $items */
    public function __construct(public array $items) {}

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
        $m = (new MailMessage)->subject('Interview coming up')->line('These interviews in your application tracker are coming up:');
        foreach ($this->items as $i) {
            $line = "- {$i['title']} at {$i['company']}: {$i['type']} on {$i['when']}";
            if ($i['where'] !== '') { $line .= " ({$i['where']})"; }
            $m->line($line);
        }
        $m->action('Open your applications', url('/applications'));

        return $m;
    }

    public function toArray(object $n): array
    {
        return ['kind' => 'interview_soon', 'count' => count($this->items), 'items' => $this->items];
    }
}

<?php

namespace App\Notifications;

use App\Models\NotificationPreference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class MatchesDigest extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, array{title:string,company:string,score:int,url:string}> $matches */
    public function __construct(public array $matches, public string $frequency) {}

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
        $m = (new MailMessage)->subject('Your '.$this->frequency.' job matches')->line('New recommended jobs since your last digest:');
        foreach ($this->matches as $j) { $m->line("- {$j['title']} at {$j['company']} (match {$j['score']}%)"); }
        $m->action('See all matches', url('/matches'));

        return $m;
    }

    public function toArray(object $n): array
    {
        return ['kind' => 'matches_digest', 'frequency' => $this->frequency, 'count' => count($this->matches), 'matches' => $this->matches];
    }
}

<?php

namespace App\Notifications;

use App\Models\NotificationPreference;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Phase N: new jobs at companies the user watches. */
class CompanyWatchAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, array{company:string,title:string,url:string}> $jobs */
    public function __construct(public array $jobs) {}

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
        $m = (new MailMessage)->subject(count($this->jobs).' new jobs at companies you watch');
        foreach ($this->jobs as $j) { $m->line("- {$j['title']} at {$j['company']}"); }
        $m->action('See your watched companies', url('/companies?view=watching'));

        return $m;
    }

    public function toArray(object $n): array
    {
        return ['kind' => 'company_watch_alert', 'count' => count($this->jobs), 'jobs' => $this->jobs];
    }
}

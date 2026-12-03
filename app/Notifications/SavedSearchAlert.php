<?php

namespace App\Notifications;

use App\Models\NotificationPreference;
use App\Models\SavedSearch;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Phase L: new jobs matching one of the user's saved searches. */
class SavedSearchAlert extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param array<int, array{title:string,company:string,url:string}> $jobs */
    public function __construct(public SavedSearch $search, public array $jobs) {}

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
        $m = (new MailMessage)->subject(count($this->jobs).' new jobs match "'.$this->search->name.'"');
        foreach ($this->jobs as $j) { $m->line("- {$j['title']} at {$j['company']}"); }
        $m->action('View matching jobs', $this->search->url());

        return $m;
    }

    public function toArray(object $n): array
    {
        return [
            'kind' => 'saved_search_alert',
            'saved_search_id' => $this->search->id,
            'name' => $this->search->name,
            'count' => count($this->jobs),
            'jobs' => $this->jobs,
            'url' => $this->search->url(),
        ];
    }
}

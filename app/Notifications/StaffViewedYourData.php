<?php

namespace App\Notifications;

use App\Models\NotificationPreference;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a candidate that staff opened their personal data: which sections and why. It never names the staff member.
 * The in-app notice is always written (it ignores channel_database); the email respects channel_email.
 */
class StaffViewedYourData extends Notification
{
    use Queueable;

    public const SECTION_LABELS = ['contact' => 'Contact details', 'profile' => 'Profile', 'applications' => 'Applications', 'posts' => 'Posts'];

    /** @param array<int,string> $sections */
    public function __construct(public array $sections, public string $reason, public ?string $ticket = null) {}

    public function via(object $n): array
    {
        // The in-app notice is a security record: it is always written. Only the email follows the user's channel_email toggle.
        return NotificationPreference::for($n)->channel_email ? ['database', 'mail'] : ['database'];
    }

    /** Section names in the reader's language. */
    public function sectionNames(): string
    {
        return collect($this->sections)->map(fn ($s) => __(self::SECTION_LABELS[$s] ?? $s))->implode(__(', '));
    }

    public function toMail(object $n): MailMessage
    {
        return (new MailMessage)->subject(__('Our staff looked at your account data'))
            ->greeting(__('Hello :name,', ['name' => $n->name]))
            ->line(__('A member of the Global Job Hunter team opened your personal data to help with your account.'))
            ->line(__('Sections viewed: :sections', ['sections' => $this->sectionNames()]))
            ->line(__('Reason given: :reason', ['reason' => $this->reason]))
            ->line(__('If this does not match something you asked for, contact support.'));
    }

    public function toArray(object $n): array
    {
        return ['kind' => 'staff_data_viewed', 'sections' => $this->sections, 'reason' => $this->reason];
    }
}

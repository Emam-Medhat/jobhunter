<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** The answer to an employer's own verification request. In-app only, and always sent: it is a reply, not activity. */
class VerificationDecided extends Notification
{
    use Queueable;

    public function __construct(public string $companyName, public bool $approved, public ?string $note = null) {}

    public function via(object $n): array
    {
        return ['database'];
    }

    public function toArray(object $n): array
    {
        return ['kind' => 'verification_decided', 'company' => $this->companyName, 'approved' => $this->approved, 'note' => $this->note, 'url' => '/employer/company'];
    }
}

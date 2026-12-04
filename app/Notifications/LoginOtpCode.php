<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class LoginOtpCode extends Notification
{
    use Queueable;

    public function __construct(public string $code, public int $ttlMinutes = 10) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('Your sign-in code'))
            ->line(__('Use this code to finish signing in:'))
            ->line($this->code)
            ->line(trans_choice('It expires in :count minute and works once.|It expires in :count minutes and works once.', $this->ttlMinutes, ['count' => $this->ttlMinutes]))
            ->line(__('If you did not try to sign in, change your password.'));
    }
}

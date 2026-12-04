<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Sent to the account owner when a two-factor recovery code is used to sign in. No staff identity, no secrets: time, IP, how many codes are left. */
class RecoveryCodeUsed extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public User $user,
        public \DateTimeInterface $at,
        public ?string $ip,
        public int $remaining,
    ) {
        $this->locale($user->locale ?: config('app.locale'));
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Security alert: a recovery code was used'));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.recovery-code-used', text: 'mail.recovery-code-used-text');
    }

    public function attachments(): array
    {
        return [];
    }
}

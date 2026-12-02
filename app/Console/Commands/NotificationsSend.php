<?php

namespace App\Console\Commands;

use App\Services\Notifications\NotificationCenter;
use Illuminate\Console\Command;

class NotificationsSend extends Command
{
    protected $signature = 'notifications:send {--kind=all : daily, weekly, followups or all}';
    protected $description = 'Send due notification digests and follow-up reminders (database channel, and mail via the configured mailer)';

    public function handle(): int
    {
        $kind = (string) $this->option('kind');
        abort_unless(in_array($kind, ['daily', 'weekly', 'followups', 'all'], true), 422);
        if (in_array($kind, ['daily', 'all'], true)) { $this->info('daily digests: '.NotificationCenter::sendDigests('daily').' users notified'); }
        if (in_array($kind, ['weekly', 'all'], true)) { $this->info('weekly digests: '.NotificationCenter::sendDigests('weekly').' users notified'); }
        if (in_array($kind, ['followups', 'all'], true)) { $this->info('follow-up reminders: '.NotificationCenter::sendFollowUps().' users notified'); }

        return self::SUCCESS;
    }
}

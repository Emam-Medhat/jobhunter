<?php

namespace App\Console\Commands;

use App\Services\Notifications\NotificationCenter;
use Illuminate\Console\Command;

class NotificationsSend extends Command
{
    protected $signature = 'notifications:send {--kind=all : daily, weekly, followups, alerts-daily, alerts-weekly, watch-alerts or all}';
    protected $description = 'Send due notification digests and follow-up reminders (database channel, and mail via the configured mailer)';

    public function handle(): int
    {
        $kind = (string) $this->option('kind');
        abort_unless(in_array($kind, ['daily', 'weekly', 'followups', 'alerts-daily', 'alerts-weekly', 'watch-alerts', 'interviews', 'all'], true), 422);
        if (in_array($kind, ['daily', 'all'], true)) { $this->info('daily digests: '.NotificationCenter::sendDigests('daily').' users notified'); }
        if (in_array($kind, ['weekly', 'all'], true)) { $this->info('weekly digests: '.NotificationCenter::sendDigests('weekly').' users notified'); }
        if (in_array($kind, ['followups', 'all'], true)) { $this->info('follow-up reminders: '.NotificationCenter::sendFollowUps().' users notified'); }

        if (in_array($kind, ['interviews', 'all'], true)) { $this->info('interview reminders: '.NotificationCenter::sendInterviewReminders().' users notified'); }
        if (in_array($kind, ['alerts-daily', 'all'], true)) { $this->info('saved-search daily alerts: '.NotificationCenter::sendSavedSearchAlerts('daily').' searches alerted'); }
        if (in_array($kind, ['alerts-weekly', 'all'], true)) { $this->info('saved-search weekly alerts: '.NotificationCenter::sendSavedSearchAlerts('weekly').' searches alerted'); }

        if (in_array($kind, ['watch-alerts', 'all'], true)) { $this->info('company watch alerts: '.NotificationCenter::sendCompanyWatchAlerts().' users alerted'); }

        return self::SUCCESS;
    }
}

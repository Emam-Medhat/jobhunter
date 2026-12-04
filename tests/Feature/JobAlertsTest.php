<?php

use App\Models\Job;
use App\Models\NotificationPreference;
use App\Models\SavedSearch;
use App\Services\Notifications\NotificationCenter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Job alerts for saved searches: in-app delivery works today, and email only goes out once a mailer
 * that actually sends is configured. This pins both halves so the SMTP switch cannot change the in-app side.
 */

function jaJob(string $title = 'Zq Alert Role'): Job
{
    return Job::create([
        'title' => $title, 'normalized_title' => mb_strtolower($title), 'company_name' => 'Alert Co',
        'status' => 'active', 'description' => 'x', 'country' => 'Egypt', 'city' => 'Cairo',
        'published_at' => now(), 'application_url' => 'https://x.test/'.bin2hex(random_bytes(4)),
        'fingerprint' => bin2hex(random_bytes(32)), 'first_discovered_at' => now(), 'last_seen_at' => now(),
    ]);
}

it('writes an in-app alert even when the user turned email off', function () {
    Mail::fake();
    $u = makeUser('candidate');
    NotificationPreference::for($u)->forceFill(['channel_email' => false, 'channel_database' => true])->save();

    $search = SavedSearch::create(['user_id' => $u->id, 'name' => 'zq search', 'filters' => ['q' => 'Zq'], 'frequency' => 'daily']);
    $search->forceFill(['created_at' => now()->subHour()])->save();
    jaJob();

    expect(NotificationCenter::sendSavedSearchAlerts('daily'))->toBe(1);

    $row = DB::table('notifications')->where('notifiable_id', $u->id)->where('data', 'like', '%saved_search_alert%')->first();
    expect($row)->not->toBeNull()
        ->and(json_decode($row->data, true)['count'])->toBe(1);

    Mail::assertNothingSent();   // email off means email off, whatever the mailer is
});

it('addresses both channels when the user keeps email on, so SMTP is the only missing piece', function () {
    Notification::fake();
    $u = makeUser('candidate');
    NotificationPreference::for($u)->forceFill(['channel_email' => true, 'channel_database' => true])->save();

    $search = SavedSearch::create(['user_id' => $u->id, 'name' => 'zq search', 'filters' => ['q' => 'Zq'], 'frequency' => 'weekly']);
    $search->forceFill(['created_at' => now()->subHour()])->save();
    jaJob();

    expect(NotificationCenter::sendSavedSearchAlerts('weekly'))->toBe(1);

    // The alert is addressed to both channels: database (in-app) and mail (delivered once MAIL_* points at SMTP).
    Notification::assertSentTo($u, \App\Notifications\SavedSearchAlert::class, function ($notification, $channels) {
        return in_array('database', $channels, true) && in_array('mail', $channels, true);
    });
});

it('sends nothing when no new job matches, and does not repeat an old one', function () {
    $u = makeUser('candidate');
    $search = SavedSearch::create(['user_id' => $u->id, 'name' => 'zq search', 'filters' => ['q' => 'Zq'], 'frequency' => 'daily']);

    // Nothing new yet: no alert, and the watermark moves so old jobs never trigger one later.
    expect(NotificationCenter::sendSavedSearchAlerts('daily'))->toBe(0)
        ->and(DB::table('notifications')->count())->toBe(0);

    // The watermark is second-accurate, so move it back before adding a job in the same second.
    SavedSearch::whereKey($search->id)->update(['last_sent_at' => now()->subMinutes(5)]);
    jaJob();
    expect(NotificationCenter::sendSavedSearchAlerts('daily'))->toBe(1);
    expect(NotificationCenter::sendSavedSearchAlerts('daily'))->toBe(0);   // the same job cannot alert twice
    expect(DB::table('notifications')->count())->toBe(1);
});

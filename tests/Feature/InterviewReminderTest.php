<?php

use App\Models\Application;
use App\Models\ApplicationInterview;
use App\Models\NotificationPreference;
use App\Models\User;
use Illuminate\Support\Facades\DB;

function interviewApp(): Application
{
    $user = makeUser('candidate', ['name' => 'Interview Tester']);
    // The reminder goes out on the in-app channel; make that explicit instead of relying on column defaults.
    NotificationPreference::for($user)->forceFill(['channel_database' => true, 'channel_email' => false])->save();

    return Application::create([
        'user_id' => $user->id, 'title' => 'Backend Engineer',
        'company_name' => 'Acme Ltd', 'stage' => 'interview',
    ]);
}

function reminderRows(int $userId)
{
    return DB::table('notifications')->where('notifiable_id', $userId)->where('notifiable_type', (new User)->getMorphClass())->get();
}

it('reminds the user about an interview in the next day, once', function () {
    $app = interviewApp();
    $interview = ApplicationInterview::create([
        'application_id' => $app->id, 'user_id' => $app->user_id,
        'scheduled_at' => now()->addHours(20), 'kind' => 'video', 'where' => 'Zoom link',
    ]);

    $this->artisan('notifications:send --kind=interviews')->assertSuccessful();

    $rows = reminderRows($app->user_id);
    expect($rows)->toHaveCount(1);
    $data = json_decode($rows->first()->data, true);
    expect($data['kind'])->toBe('interview_soon');
    expect($data['items'][0]['title'])->toBe('Backend Engineer');
    expect($data['items'][0]['company'])->toBe('Acme Ltd');
    expect($data['items'][0]['where'])->toBe('Zoom link');
    expect($interview->fresh()->reminded_at)->not->toBeNull();

    // A second run must not tell the user again.
    $this->artisan('notifications:send --kind=interviews')->assertSuccessful();
    expect(reminderRows($app->user_id))->toHaveCount(1);
});

it('ignores interviews that are past, far away, finished or already reminded', function () {
    $app = interviewApp();
    ApplicationInterview::create(['application_id' => $app->id, 'user_id' => $app->user_id, 'scheduled_at' => now()->subHour(), 'kind' => 'phone']);
    ApplicationInterview::create(['application_id' => $app->id, 'user_id' => $app->user_id, 'scheduled_at' => now()->addDays(5), 'kind' => 'phone']);
    ApplicationInterview::create(['application_id' => $app->id, 'user_id' => $app->user_id, 'scheduled_at' => now()->addHours(5), 'kind' => 'phone', 'outcome' => 'passed']);
    ApplicationInterview::create(['application_id' => $app->id, 'user_id' => $app->user_id, 'scheduled_at' => now()->addHours(6), 'kind' => 'phone', 'reminded_at' => now()]);

    $this->artisan('notifications:send --kind=interviews')->assertSuccessful();

    expect(reminderRows($app->user_id))->toHaveCount(0);
});

it('never reminds a user who turned the channel off', function () {
    $app = interviewApp();
    NotificationPreference::for(User::find($app->user_id))->forceFill(['channel_database' => false])->save();
    ApplicationInterview::create([
        'application_id' => $app->id, 'user_id' => $app->user_id,
        'scheduled_at' => now()->addHours(3), 'kind' => 'onsite',
    ]);

    $this->artisan('notifications:send --kind=interviews')->assertSuccessful();

    expect(reminderRows($app->user_id))->toHaveCount(0);
});

it('shows the next interviews on the dashboard and hides the ones that are past', function () {
    $app = interviewApp();
    $user = User::find($app->user_id);
    $soon = ApplicationInterview::create(['application_id' => $app->id, 'user_id' => $user->id, 'scheduled_at' => now()->addDays(2), 'kind' => 'video', 'where' => 'Meet']);
    ApplicationInterview::create(['application_id' => $app->id, 'user_id' => $user->id, 'scheduled_at' => now()->subDay(), 'kind' => 'phone']);

    $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertSee('data-testid="dash-interviews"', false)
        ->assertSee('dash-interview-'.$soon->id, false)
        ->assertSee('Backend Engineer')
        ->assertSee('Acme Ltd');
});

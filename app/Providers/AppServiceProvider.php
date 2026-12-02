<?php

namespace App\Providers;

use App\Models\CandidateProfile;
use App\Models\User;
use App\Policies\CandidateProfilePolicy;
use App\Policies\UserPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        \Livewire\Livewire::addPersistentMiddleware([\App\Http\Middleware\EnsureStaff::class, \App\Http\Middleware\EnsureActive::class]);

        Gate::policy(CandidateProfile::class, CandidateProfilePolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        $key = fn (Request $r) => $r->user()?->id ?: $r->ip();

        RateLimiter::for('login', fn (Request $r) => Limit::perMinute(5)->by(strtolower((string) $r->input('email')).'|'.$r->ip()));
        RateLimiter::for('register', fn (Request $r) => Limit::perHour(10)->by($r->ip()));
        RateLimiter::for('search', fn (Request $r) => Limit::perMinute(60)->by($key($r)));
        RateLimiter::for('ai', fn (Request $r) => Limit::perMinute(10)->by($key($r)));
        RateLimiter::for('applications', fn (Request $r) => Limit::perMinute(30)->by($key($r)));

        // Phase G: record every scheduled command run for the admin scheduler monitor.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\ScheduledTaskFinished::class, [\App\Services\Admin\ScheduledTaskRecorder::class, 'finished']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\ScheduledTaskFailed::class, [\App\Services\Admin\ScheduledTaskRecorder::class, 'failed']);
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\ScheduledTaskSkipped::class, [\App\Services\Admin\ScheduledTaskRecorder::class, 'skipped']);
    }
}

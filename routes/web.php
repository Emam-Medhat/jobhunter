<?php

use App\Livewire\Admin\AuditLogs;
use App\Livewire\Admin\Credentials as AdminCredentials;
use App\Livewire\Admin\Merges as AdminMerges;
use App\Livewire\Admin\AiUsage as AdminAiUsage;
use App\Livewire\Admin\JobIntelligence as AdminJobIntel;
use App\Livewire\Admin\Overview;
use App\Livewire\Admin\Sources as AdminSources;
use App\Livewire\Admin\Users as AdminUsers;
use App\Livewire\Auth\ForgotPassword;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Auth\ResetPassword;
use App\Livewire\Auth\TwoFactorChallenge;
use App\Livewire\Auth\VerifyEmail;
use App\Livewire\Candidate\Dashboard;
use App\Livewire\Candidate\JobDetail;
use App\Livewire\Candidate\Jobs;
use App\Livewire\Candidate\ProfileForm;
use App\Livewire\Settings\Privacy;
use App\Livewire\Settings\Security;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    // Real counts only: a number is rendered from the database or not rendered at all.
    return view('welcome', [
        'jobCount' => \App\Models\Job::query()->where('status', 'active')->count(),
        'companyCount' => \App\Models\Company::count(),
        // Sources that actually produced at least one stored posting, not the ones merely configured.
        'sources' => \App\Models\Source::query()
            ->whereExists(fn ($q) => $q->select(\Illuminate\Support\Facades\DB::raw(1))->from('source_job_records')
                ->whereColumn('source_job_records.source_id', 'sources.id'))
            ->orderBy('name')->get(['id', 'name', 'attribution_text']),
        'latest' => \App\Models\Job::query()->where('status', 'active')->whereNotNull('published_at')
            ->latest('published_at')->limit(6)->get(['id', 'title', 'company_name', 'location', 'workplace_type', 'published_at']),
    ]);
})->name('home');

// SEO: only pages a signed-out visitor can actually read are listed. Job and company pages need a sign-in today,
// so they are deliberately absent rather than listed and blocked.
Route::get('/sitemap.xml', function () {
    $urls = [route('home'), route('login'), route('register')];

    // The public listing pages are the only crawlable job content. Same rule as PublicJobController: active, not
    // employer-posted, and every source allows public display. A job that stops qualifying simply drops out.
    // Capped so the file stays small on a shared host; the cap is far above what this catalogue has.
    $listingIds = \App\Models\Job::query()
        ->where('status', 'active')
        ->whereNull('posted_by_user_id')
        ->whereHas('records', fn ($q) => $q->whereHas('source', fn ($s) => $s->where('public_visible', true)))
        ->whereDoesntHave('records', fn ($q) => $q->whereHas('source', fn ($s) => $s->where('public_visible', false)))
        ->orderByDesc('last_seen_at')
        ->limit(5000)
        ->pluck('id');

    foreach ($listingIds as $id) {
        $urls[] = route('public.job', $id);
    }
    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
    foreach ($urls as $u) {
        $xml .= '  <url><loc>'.e($u).'</loc></url>'."\n";
    }
    $xml .= '</urlset>'."\n";

    return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
})->middleware('throttle:60,1')->name('sitemap');

// robots.txt is served from here, not from public/, because the sitemap line must be the real absolute URL.
// Public and crawlable: the landing page, the public listing pages, sign-in and registration. The rest needs a login.
Route::get('/robots.txt', function () {
    $lines = [
        '# Global Job Hunter',
        '# Public and crawlable: the landing page, /listing/{job} for the jobs whose source allows public',
        '# display, and the sign-in and registration pages. Everything else sits behind a login.',
        '',
        'User-agent: *',
        'Allow: /',
        'Allow: /listing/',
    ];
    foreach (['/dashboard', '/jobs', '/companies', '/applications', '/messages', '/profile', '/feed', '/connections',
        '/people', '/matches', '/cvs', '/settings', '/notifications', '/saved-searches', '/plan', '/market',
        '/employer', '/admin', '/up'] as $path) {
        $lines[] = 'Disallow: '.$path;
    }
    $lines[] = '';
    $lines[] = 'Sitemap: '.url('/sitemap.xml');

    return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
})->middleware('throttle:60,1')->name('robots');

// Public profile: reachable without signing in, but only for users who turned visibility on.
Route::get('/p/{slug}', [\App\Http\Controllers\PublicProfileController::class, 'show'])
    ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
    ->middleware('throttle:120,1')
    ->name('profile.public');

Route::middleware('guest')->group(function () {
    Route::get('/register', Register::class)->name('register');
    Route::get('/login', Login::class)->name('login');
    Route::get('/forgot-password', ForgotPassword::class)->name('password.request');
    Route::get('/reset-password/{token}', ResetPassword::class)->name('password.reset');
    Route::get('/two-factor-challenge', TwoFactorChallenge::class)->name('two-factor.challenge');
    Route::get('/login/otp', \App\Livewire\Auth\OtpChallenge::class)->name('otp.challenge');

    // Sign-in with a third-party account. The path is fixed on purpose: the redirect URI registered
    // with each provider is APP_URL + /auth/{provider}/callback, and OAUTH-SETUP.md lists it.
    Route::get('/auth/{provider}/redirect', [\App\Http\Controllers\Auth\SocialAuthController::class, 'redirect'])
        ->whereIn('provider', array_keys(config('oauth.providers')))
        ->middleware('throttle:30,1')
        ->name('social.redirect');
    Route::get('/auth/{provider}/callback', [\App\Http\Controllers\Auth\SocialAuthController::class, 'callback'])
        ->whereIn('provider', array_keys(config('oauth.providers')))
        ->middleware('throttle:30,1')
        ->name('social.callback');
});

Route::middleware('auth')->group(function () {
    Route::get('/email/verify', VerifyEmail::class)->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', function (EmailVerificationRequest $request) {
        $request->fulfill();

        return redirect()->route('dashboard');
    })->middleware('signed')->name('verification.verify');

    Route::post('/logout', function () {
        Auth::logout();
        request()->session()->invalidate();
        request()->session()->regenerateToken();

        return redirect()->route('home');
    })->name('logout');
});

// Language switch is guest-accessible: guests keep their pick in the session,
// signed-in users on their account (SetUserLocale reads the user first).
Route::post('/language/{locale}', function (\Illuminate\Http\Request $request, string $locale) {
    abort_unless(in_array($locale, \App\Http\Middleware\SetUserLocale::LOCALES, true), 404);
    if ($request->user()) {
        $request->user()->forceFill(['locale' => $locale])->save();
    } else {
        $request->session()->put('locale', $locale);
    }
    app()->setLocale($locale);

    return back();
})->name('language.switch');

Route::get('/listing/{job}', [\App\Http\Controllers\PublicJobController::class, 'show'])->whereNumber('job')->name('public.job');

Route::middleware(['auth', 'active', 'verified'])->group(function () {
    Route::get('/dashboard', Dashboard::class)->name('dashboard');
    Route::get('/jobs', Jobs::class)->name('jobs');
    Route::get('/jobs/{job}', JobDetail::class)->whereNumber('job')->name('jobs.show');
    Route::get('/jobs/{job}/ai', \App\Livewire\Candidate\JobAi::class)->whereNumber('job')->name('jobs.ai');
    Route::get('/applications', \App\Livewire\Candidate\Applications::class)->name('applications');
    Route::get('/messages', \App\Livewire\Messaging\Inbox::class)->name('messages');
    Route::get('/companies', \App\Livewire\Candidate\Companies::class)->name('companies');
    Route::get('/companies/{company}', \App\Livewire\Candidate\CompanyDetail::class)->whereNumber('company')->name('companies.show');
    Route::get('/market', \App\Livewire\Candidate\Market::class)->name('market');
    Route::prefix('employer')->name('employer.')->group(function () {
        Route::get('/', \App\Livewire\Employer\Dashboard::class)->name('dashboard');
        Route::get('/jobs', \App\Livewire\Employer\Jobs::class)->name('jobs');
        Route::get('/company', \App\Livewire\Employer\CompanyProfile::class)->name('company');
        Route::get('/candidates', \App\Livewire\Employer\Applicants::class)->name('applicants');
    });
    Route::get('/profile', ProfileForm::class)->name('profile');
    // Interactions on someone else's public profile. Both refuse your own profile and private profiles.
    Route::post('/p/{slug}/block', [\App\Http\Controllers\ProfileBlockController::class, 'store'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->middleware('throttle:20,1')->name('profile.block');
    Route::delete('/p/{slug}/block', [\App\Http\Controllers\ProfileBlockController::class, 'destroy'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->middleware('throttle:20,1')->name('profile.unblock');
    Route::post('/p/{slug}/recommend', [\App\Http\Controllers\ProfileInteractionController::class, 'recommend'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->middleware('throttle:20,1')->name('profile.recommend');
    Route::post('/p/{slug}/endorse/{skill}', [\App\Http\Controllers\ProfileInteractionController::class, 'endorse'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->whereNumber('skill')->middleware('throttle:60,1')->name('profile.endorse');
    Route::get('/feed', \App\Livewire\Social\Feed::class)->name('feed');
    Route::get('/connections', \App\Livewire\Social\Connections::class)->name('connections');
    Route::get('/people', \App\Livewire\Social\PeopleSearch::class)->name('people');
    Route::get('/matches', \App\Livewire\Candidate\Matches::class)->name('matches');
    Route::get('/matches/tune', \App\Livewire\Candidate\MatchTuning::class)->name('matches.tune');
    Route::get('/cvs', \App\Livewire\Candidate\Cvs::class)->name('cvs');
    Route::get('/cvs/{cv}', \App\Livewire\Candidate\CvReview::class)->whereNumber('cv')->name('cvs.review');
    Route::get('/cvs/{cv}/optimize', \App\Livewire\Candidate\CvOptimize::class)->whereNumber('cv')->name('cvs.optimize');
    Route::get('/jobs/{job}/tailor', function (int $job) {
        $cv = \App\Models\Cv::where('user_id', auth()->id())->where('is_default', true)->first();
        return $cv ? redirect()->route('cvs.optimize', ['cv' => $cv->id, 'job' => $job]) : redirect()->route('cvs');
    })->whereNumber('job')->name('jobs.tailor');
    Route::get('/cvs/{cv}/download', function (\App\Models\Cv $cv) {
        abort_unless($cv->user_id === auth()->id(), 404);   // 404, not 403: do not reveal that the id exists
        return \Illuminate\Support\Facades\Storage::disk(\App\Models\Cv::DISK)->download($cv->storage_path, $cv->original_name, ['X-Content-Type-Options' => 'nosniff']);
    })->whereNumber('cv')->middleware(['throttle:60,1', 'signed'])->name('cvs.download');
    Route::get('/settings/security', Security::class)->name('settings.security');
    Route::get('/settings/notifications', \App\Livewire\Candidate\NotificationSettings::class)->name('settings.notifications');
    Route::get('/notifications', \App\Livewire\Candidate\Notifications::class)->name('notifications');
    Route::get('/settings/privacy', Privacy::class)->name('settings.privacy');
    Route::get('/settings/blocked', \App\Livewire\Settings\BlockedUsers::class)->name('settings.blocked');
    Route::get('/plan', \App\Livewire\Candidate\MyPlan::class)->name('my-plan');
    Route::get('/settings/appearance', \App\Livewire\Candidate\UxPrefs::class)->name('settings.appearance');
    Route::get('/saved-searches', \App\Livewire\Candidate\SavedSearches::class)->name('saved-searches');
    Route::get('/settings/api', \App\Livewire\Candidate\ApiTokens::class)->name('settings.api');
});

Route::middleware(['auth', 'active', 'verified', 'staff'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/', Overview::class)->name('overview');
    Route::get('/analytics', \App\Livewire\Admin\Analytics::class)->name('analytics');
    Route::get('/users', AdminUsers::class)->name('users');
    Route::get('/users/{user}', \App\Livewire\Admin\UserDetail::class)->name('user');
    Route::get('/sources', AdminSources::class)->name('sources');
    Route::get('/credentials', AdminCredentials::class)->name('credentials');
    Route::get('/settings', \App\Livewire\Admin\SystemSettings::class)->name('settings');
    Route::get('/merges', AdminMerges::class)->name('merges');
    Route::get('/ai-usage', AdminAiUsage::class)->name('ai-usage');
    Route::get('/job-intelligence', AdminJobIntel::class)->name('job-intelligence');
    Route::get('/audit-logs', AuditLogs::class)->name('audit');
    Route::get('/moderation', \App\Livewire\Admin\Moderation::class)->name('moderation');
    Route::get('/company-reviews', \App\Livewire\Admin\AdminCompanyReviews::class)->name('company-reviews');
    Route::get('/verifications', \App\Livewire\Admin\Verifications::class)->name('verifications');
    Route::get('/health', \App\Livewire\Admin\Health::class)->name('health');
    Route::get('/queue', \App\Livewire\Admin\QueueMonitor::class)->name('queue');
    Route::get('/scheduler', \App\Livewire\Admin\SchedulerMonitor::class)->name('scheduler');
    Route::get('/failed-jobs', \App\Livewire\Admin\FailedJobs::class)->name('failed-jobs');
    Route::get('/source-health', \App\Livewire\Admin\SourceHealth::class)->name('source-health');
    Route::get('/usage', \App\Livewire\Admin\Usage::class)->name('usage');
    Route::get('/plans', \App\Livewire\Admin\Plans::class)->name('plans');
    Route::get('/invoices', \App\Livewire\Admin\Invoices::class)->name('invoices');
});

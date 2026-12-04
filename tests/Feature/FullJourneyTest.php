<?php

use App\Livewire\Auth\Register;
use App\Livewire\Candidate\Applications;
use App\Livewire\Candidate\JobDetail;
use App\Livewire\Candidate\Jobs as JobsPage;
use App\Livewire\Candidate\ProfileForm;
use App\Livewire\Employer\Jobs as EmployerJobs;
use App\Models\Application;
use App\Models\Company;
use App\Models\EmployerMember;
use App\Models\Job;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;

/**
 * One journey on a fresh install, nothing pre-seeded: an employer posts a job, a candidate registers,
 * verifies the email link, fills the profile, finds the job, tracks and applies (record only), and the
 * employer sees the person. Every step reads and writes the real MySQL test database.
 */
it('runs register, verify, profile, search, apply, employer view, stage moves end to end', function () {
    RateLimiter::clear('register:127.0.0.1');
    app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run();   // what the installer seeds

    // Employer side exists first, as on a real install: one account, one claimed company, one live posting.
    $emp = User::factory()->create();
    $company = Company::create(['name' => 'Journey Robotics', 'normalized_name' => 'journey robotics', 'owner_user_id' => $emp->id, 'claimed_at' => now()]);
    EmployerMember::create(['company_id' => $company->id, 'user_id' => $emp->id, 'role' => 'owner']);
    Livewire::actingAs($emp)->test(EmployerJobs::class)
        ->set('title', 'Journey Firmware Engineer')->set('description', 'We build warehouse robots and need an engineer who can ship firmware and talk to customers.')
        ->set('application_url', 'https://journey.example/apply')->set('location', 'Cairo, Egypt')->call('post')->assertHasNoErrors();
    $job = Job::where('title', 'Journey Firmware Engineer')->firstOrFail();
    auth()->logout();

    // 1. Register: a candidate account, profile row and role are created, and the user lands on the verify notice.
    Livewire::test(Register::class)->set('name', 'Mona Journey')->set('email', 'mona@journey.test')
        ->set('password', 'Str0ngPassw0rd')->set('password_confirmation', 'Str0ngPassw0rd')->call('register')->assertRedirect(route('verification.notice'));
    $mona = User::where('email', 'mona@journey.test')->firstOrFail();
    expect($mona->hasRole('candidate'))->toBeTrue()->and($mona->email_verified_at)->toBeNull();

    // 2. Unverified users cannot reach the app.
    $this->actingAs($mona)->get('/jobs')->assertRedirect(route('verification.notice'));

    // 3. Verify through the signed link, as the email would carry it.
    $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), ['id' => $mona->id, 'hash' => sha1($mona->getEmailForVerification())]);
    $this->actingAs($mona)->get($url)->assertRedirect(route('dashboard'));
    expect($mona->fresh()->email_verified_at)->not->toBeNull();

    // 4. Complete the profile.
    Livewire::actingAs($mona->fresh())->test(ProfileForm::class)
        ->set('form.headline', 'Embedded firmware engineer')->set('form.current_country', 'Egypt')->set('form.current_city', 'Cairo')
        ->set('form.years_of_experience', 5)->set('skills_text', 'C, Firmware, Linux')->call('save')->assertHasNoErrors();
    expect($mona->candidateProfile->fresh()->headline)->toBe('Embedded firmware engineer')->and($mona->candidateProfile->skills()->count())->toBe(3);

    // 5. Search finds the employer's job by company name and not on an unrelated query. (Title words use MySQL FULLTEXT, which only sees committed rows, so inside the test transaction the company-name path is the honest one.)
    $this->actingAs($mona->fresh());
    Livewire::test(JobsPage::class)->set('q', 'Journey Robotics')->assertSee('Journey Firmware Engineer');
    Livewire::test(JobsPage::class)->set('q', 'zzzznothing')->assertDontSee('Journey Firmware Engineer');

    // 6. Apply: the tracker records it. Nothing is sent to the employer on the candidate's behalf.
    Livewire::test(JobDetail::class, ['job' => $job])->call('track')->assertSee(__('In your applications as :stage.', ['stage' => __(Application::STAGES['wishlist'])]));
    $app = Application::where('user_id', $mona->id)->where('job_id', $job->id)->firstOrFail();
    expect($app->stage)->toBe('wishlist');
    Livewire::test(Applications::class)->call('move', $app->id, 'applied');
    expect($app->fresh()->stage)->toBe('applied')->and($app->fresh()->applied_at)->not->toBeNull();
    // Moving a card by hand is private tracking. Only marking the job as applied makes the employer see it, as self-reported.
    expect($app->fresh()->marked_applied_at)->toBeNull();
    Livewire::test(JobDetail::class, ['job' => $job])->call('toggle', 'applied');
    expect($app->fresh()->marked_applied_at)->not->toBeNull();
    expect(DB::table('notifications')->where('notifiable_id', $emp->id)->count())->toBe(0);   // nothing was auto-submitted or pushed

    // 7. The employer sees the person on the candidates page, and no other company's employer does.
    auth()->logout();
    $this->actingAs($emp)->get(route('employer.applicants'))->assertOk()->assertSee('Journey Firmware Engineer');
    $other = User::factory()->create();
    $oc = Company::create(['name' => 'Other Co', 'normalized_name' => 'other co', 'owner_user_id' => $other->id, 'claimed_at' => now()]);
    EmployerMember::create(['company_id' => $oc->id, 'user_id' => $other->id, 'role' => 'owner']);
    $this->actingAs($other)->get(route('employer.applicants'))->assertOk()->assertDontSee('Journey Firmware Engineer');

    // 8. The candidate moves their own record through the stages; each move is logged in the history.
    foreach (['interview', 'offer'] as $stage) {
        $this->actingAs($mona->fresh());
        Livewire::test(Applications::class)->call('move', $app->id, $stage);
    }
    expect($app->fresh()->stage)->toBe('offer')
        ->and(DB::table('application_events')->where('application_id', $app->id)->where('type', 'stage_changed')->count())->toBeGreaterThanOrEqual(3);
});

it('shows the employer verified status as an icon plus the word, never a bare Yes or No', function () {
    $emp = User::factory()->create();
    $c = Company::create(['name' => 'Tick Co', 'normalized_name' => 'tick co', 'owner_user_id' => $emp->id, 'claimed_at' => now()]);
    EmployerMember::create(['company_id' => $c->id, 'user_id' => $emp->id, 'role' => 'owner']);
    $this->actingAs($emp)->get('/employer')->assertOk()->assertSee('Not verified')->assertDontSee('<strong>No</strong>', false);
    $c->forceFill(['verified_at' => now()])->save();
    $this->actingAs($emp)->get('/employer')->assertOk()->assertSee('Verified')->assertSee('M4 12l5 5L20 6', false)->assertDontSee('Not verified');
});

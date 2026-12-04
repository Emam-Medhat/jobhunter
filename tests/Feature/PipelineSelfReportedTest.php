<?php

use App\Livewire\Candidate\JobDetail;
use App\Livewire\Candidate\Jobs as JobsList;
use App\Models\Application;
use App\Models\Company;
use App\Models\Job;
use App\Models\User;
use App\Services\Applications\ApplicationTracker;
use Livewire\Livewire;

function pipeJob(?Company $company = null, ?User $poster = null): Job
{
    static $n = 0;
    $n++;

    return Job::create(['title' => "Pipe Role $n", 'normalized_title' => "pipe role $n", 'company_id' => $company?->id, 'company_name' => $company?->name ?? 'Pipe Co', 'fingerprint' => "pipe$n", 'application_url' => 'https://pipe.example/apply', 'status' => 'active', 'posted_by_user_id' => $poster?->id, 'first_discovered_at' => now(), 'last_seen_at' => now()]);
}

it('creates a pipeline row at Applied, stamped self-reported, when a job is marked applied from the job page and from the list', function () {
    $u = User::factory()->create();
    $a = pipeJob();
    $b = pipeJob();

    Livewire::actingAs($u)->test(JobDetail::class, ['job' => $a])->call('toggle', 'applied');
    Livewire::actingAs($u)->test(JobsList::class)->call('toggle', $b->id, 'applied');

    foreach ([$a, $b] as $job) {
        $row = Application::where('user_id', $u->id)->where('job_id', $job->id)->first();
        expect($row)->not->toBeNull()->and($row->stage)->toBe('applied')->and($row->marked_applied_at)->not->toBeNull();
    }
});

it('withdraws an untouched self-reported row when the mark is undone', function () {
    $u = User::factory()->create();
    $job = pipeJob();

    $page = Livewire::actingAs($u)->test(JobDetail::class, ['job' => $job]);
    $page->call('toggle', 'applied')->call('toggle', 'applied');

    $row = Application::where('user_id', $u->id)->where('job_id', $job->id)->first();
    expect($row)->not->toBeNull()->and($row->stage)->toBe('withdrawn')->and($row->marked_applied_at)->not->toBeNull();
    expect(DB::table('job_user_states')->where('user_id', $u->id)->where('job_id', $job->id)->value('applied_at'))->toBeNull();
});

it('keeps a row that has moved on or has work in it when the mark is undone', function () {
    $u = User::factory()->create();
    $moved = pipeJob();
    $noted = pipeJob();

    $row = ApplicationTracker::markApplied($u, $moved);
    ApplicationTracker::move($row, 'interview');
    expect(ApplicationTracker::unmarkApplied($u, $moved))->toBe('kept');
    expect($row->fresh()->stage)->toBe('interview');

    $row2 = ApplicationTracker::markApplied($u, $noted);
    ApplicationTracker::update($row2, ['notes' => 'Spoke to the recruiter on the phone.']);
    expect(ApplicationTracker::unmarkApplied($u, $noted))->toBe('kept');
    expect($row2->fresh()->stage)->toBe('applied')->and($row2->fresh()->notes)->toBe('Spoke to the recruiter on the phone.');
});

it('puts a job that was already saved back to Saved instead of withdrawing it', function () {
    $u = User::factory()->create();
    $job = pipeJob();
    ApplicationTracker::fromJob($u, $job);

    ApplicationTracker::markApplied($u, $job);
    expect(ApplicationTracker::unmarkApplied($u, $job))->toBe('restored');
    expect(Application::where('user_id', $u->id)->where('job_id', $job->id)->value('stage'))->toBe('wishlist');
});

it('tells the employer it was self-reported and links only a public profile', function () {
    $owner = User::factory()->create();
    $company = Company::create(['name' => 'Pipe Employer', 'normalized_name' => 'pipe employer', 'owner_user_id' => $owner->id, 'claimed_at' => now(), 'discovery_source' => 'employer']);
    $job = pipeJob($company, $owner);
    $pub = User::factory()->create(['name' => 'Public Pia', 'profile_public' => true, 'profile_slug' => 'public-pia']);
    $priv = User::factory()->create(['name' => 'Hidden Hal', 'profile_public' => false]);
    $rowPub = ApplicationTracker::markApplied($pub, $job);
    $rowPriv = ApplicationTracker::markApplied($priv, $job);

    $res = $this->actingAs($owner)->get('/employer/candidates')->assertOk();
    $res->assertSee('not received through this site')
        ->assertSee('Self-reported by the candidate')
        ->assertSee('Public Pia')
        ->assertSee(route('profile.public', 'public-pia'), false)
        ->assertDontSee('Hidden Hal')
        ->assertSee('Private profile');
});

it('shows the candidate that the row is self-reported in their own pipeline', function () {
    $u = User::factory()->create();
    ApplicationTracker::markApplied($u, pipeJob());

    $this->actingAs($u)->get('/applications')->assertOk()->assertSee('Nothing was sent to the employer');
});

it('tells a candidate with a private profile that the employer sees only a number, and stays quiet when public or not employer-posted', function () {
    $owner = User::factory()->create();
    $mine = pipeJob(null, $owner);
    $mine2 = pipeJob(null, $owner);
    $plain = pipeJob();
    $priv = User::factory()->create(['profile_public' => false]);
    $pub = User::factory()->create(['profile_public' => true, 'profile_slug' => 'open-ola']);

    Livewire::actingAs($priv)->test(JobDetail::class, ['job' => $mine])->call('toggle', 'applied')
        ->assertSee('only see a candidate number')->assertSee('Make my profile public');
    Livewire::actingAs($priv)->test(JobsList::class)->call('toggle', $mine2->id, 'applied')
        ->assertSee('only see a candidate number');
    Livewire::actingAs($priv)->test(JobDetail::class, ['job' => $plain])->call('toggle', 'applied')->assertDontSee('only see a candidate number');
    Livewire::actingAs($pub)->test(JobDetail::class, ['job' => $mine])->call('toggle', 'applied')->assertDontSee('only see a candidate number');
});

it('describes what marking as applied does on the My applications header', function () {
    $this->actingAs(User::factory()->create())->get('/applications')->assertOk()
        ->assertSee('self-reported applicant')
        ->assertDontSee('nothing is sent to employers');
});

it('shows the audience line before the click, on the job page and the list, for public and private candidates, and only on employer-posted jobs', function () {
    $owner = User::factory()->create();
    $mine = pipeJob(null, $owner);
    $plain = pipeJob();
    $priv = User::factory()->create(['profile_public' => false]);
    $pub = User::factory()->create(['profile_public' => true, 'profile_slug' => 'aud-ola']);

    foreach ([[$priv, 'as a candidate number only'], [$pub, 'with your name and public profile']] as [$user, $line]) {
        Livewire::actingAs($user)->test(JobDetail::class, ['job' => $mine])->assertSee($line)->assertSeeHtml('data-testid="applied-audience"');
        Livewire::actingAs($user)->test(JobsList::class)->assertSee($line);
        Livewire::actingAs($user)->test(JobDetail::class, ['job' => $plain])->assertDontSeeHtml('data-testid="applied-audience"');
    }

    // once marked, the line is gone (the choice was made)
    Livewire::actingAs($pub)->test(JobDetail::class, ['job' => $mine])->call('toggle', 'applied')->assertDontSeeHtml('data-testid="applied-audience"');
});

it('lists to the employer only self-reported marks: a track-only row and a legacy unstamped row do not appear', function () {
    $owner = User::factory()->create(['name' => 'Emp Owner']);
    $company = Company::create(['name' => 'Visible Co', 'normalized_name' => 'visible co', 'owner_user_id' => $owner->id, 'claimed_at' => now(), 'discovery_source' => 'employer']);
    $job = pipeJob($company, $owner);
    $marked = User::factory()->create(['name' => 'Marked Mona', 'profile_public' => true, 'profile_slug' => 'marked-mona']);
    $tracked = User::factory()->create(['name' => 'Tracked Tarek', 'profile_public' => true, 'profile_slug' => 'tracked-tarek']);
    $legacy = User::factory()->create(['name' => 'Legacy Laila', 'profile_public' => true, 'profile_slug' => 'legacy-laila']);
    $withdrew = User::factory()->create(['name' => 'Withdrew Wael', 'profile_public' => true, 'profile_slug' => 'withdrew-wael']);

    ApplicationTracker::markApplied($marked, $job);
    ApplicationTracker::fromJob($tracked, $job);                   // "Track in my applications": wishlist, no stamp
    ApplicationTracker::fromJob($legacy, $job, 'applied');          // the pre-PIPE1 job-page path: applied stage, no stamp
    ApplicationTracker::markApplied($withdrew, $job);
    ApplicationTracker::unmarkApplied($withdrew, $job);             // withdrawn row keeps its stamp

    expect(Application::where('user_id', $legacy->id)->first()->marked_applied_at)->toBeNull();

    $this->actingAs($owner)->get(route('employer.applicants'))->assertOk()
        ->assertSee('Marked Mona')->assertSee('Withdrew Wael')->assertSee('Withdrawn by the candidate')
        ->assertDontSee('Tracked Tarek')->assertDontSee('Legacy Laila');
});

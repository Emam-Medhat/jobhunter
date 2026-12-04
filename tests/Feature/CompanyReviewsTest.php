<?php

use App\Livewire\Candidate\CompanyDetail;
use App\Models\Application;
use App\Models\Company;
use App\Models\CompanyReview;
use App\Models\CompanyWatch;
use App\Models\Job;
use Livewire\Livewire;

/** Phase REV1: company reviews, only from people who track the company or applied to its jobs. */

function revCompany(): Company
{
    return Company::create(['name' => 'Review Fixture Ltd', 'normalized_name' => 'review fixture ltd', 'country' => 'Egypt', 'city' => 'Cairo']);
}

it('shows an honest empty state when a company has no reviews', function () {
    $company = revCompany();
    $viewer = makeUser();

    Livewire::actingAs($viewer)->test(CompanyDetail::class, ['company' => $company])->call('setTab', 'reviews')
        ->assertSee('No reviews yet.')
        ->assertDontSee('0.0 / 5');
});

it('lets someone who follows the company write a review', function () {
    $company = revCompany();
    $user = makeUser();
    CompanyWatch::create(['user_id' => $user->id, 'company_id' => $company->id]);

    Livewire::actingAs($user)->test(CompanyDetail::class, ['company' => $company])->call('setTab', 'reviews')
        ->assertSee('Write a review')
        ->set('rating', 4)->set('reviewTitle', 'Solid engineering culture')
        ->set('reviewBody', 'Clear review process and a team that documents what it builds.')
        ->call('submitReview')->assertHasNoErrors()->assertSet('message', 'Review saved.');

    expect(CompanyReview::count())->toBe(1)
        ->and(CompanyReview::first()->rating)->toBe(4);

    Livewire::actingAs($user)->test(CompanyDetail::class, ['company' => $company])->call('setTab', 'reviews')
        ->assertSee('Solid engineering culture')
        ->assertSee('4 / 5');
});

it('lets someone who applied to one of its jobs write a review', function () {
    $company = revCompany();
    $user = makeUser();
    $job = Job::create([
        'title' => 'Backend Developer', 'normalized_title' => 'backend developer', 'company_id' => $company->id,
        'company_name' => $company->name, 'status' => 'active',
        'application_url' => 'https://example.test/jobs/1', 'fingerprint' => str_repeat('a', 64),
        'first_discovered_at' => now(), 'last_seen_at' => now(),
    ]);
    Application::create(['user_id' => $user->id, 'job_id' => $job->id, 'title' => $job->title, 'company_name' => $company->name, 'stage' => 'applied']);

    Livewire::actingAs($user)->test(CompanyDetail::class, ['company' => $company])->call('setTab', 'reviews')
        ->set('rating', 5)->set('reviewBody', 'Interviewed here and the process was well organised.')
        ->call('submitReview')->assertHasNoErrors();

    expect(CompanyReview::count())->toBe(1);
});

it('refuses a review from someone with no relationship to the company', function () {
    $company = revCompany();
    $stranger = makeUser();

    Livewire::actingAs($stranger)->test(CompanyDetail::class, ['company' => $company])->call('setTab', 'reviews')
        ->assertSee('Follow this company or apply to one of its jobs to write a review.')
        ->set('rating', 5)->set('reviewBody', 'I have never worked here but here is my opinion.')
        ->call('submitReview')->assertStatus(403);

    expect(CompanyReview::count())->toBe(0);
});

it('validates the rating and the body, and keeps one review per person', function () {
    $company = revCompany();
    $user = makeUser();
    CompanyWatch::create(['user_id' => $user->id, 'company_id' => $company->id]);

    Livewire::actingAs($user)->test(CompanyDetail::class, ['company' => $company])->call('setTab', 'reviews')
        ->set('rating', 9)->set('reviewBody', 'too short')
        ->call('submitReview')->assertHasErrors(['rating', 'reviewBody']);

    Livewire::actingAs($user)->test(CompanyDetail::class, ['company' => $company])->call('setTab', 'reviews')
        ->set('rating', 3)->set('reviewBody', 'A first review that is long enough to pass validation.')
        ->call('submitReview')->assertHasNoErrors();
    Livewire::actingAs($user)->test(CompanyDetail::class, ['company' => $company])->call('setTab', 'reviews')
        ->set('rating', 5)->set('reviewBody', 'An updated review that replaces the first one entirely.')
        ->call('submitReview')->assertHasNoErrors();

    expect(CompanyReview::count())->toBe(1)
        ->and(CompanyReview::first()->rating)->toBe(5);
});

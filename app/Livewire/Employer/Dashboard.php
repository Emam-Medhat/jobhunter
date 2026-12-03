<?php

namespace App\Livewire\Employer;

use App\Models\Application;
use App\Models\Company;
use App\Models\EmployerMember;
use App\Models\Job;
use App\Services\Sources\Normalizer;
use App\Services\Employer\EmployerAccess;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** The employer side: one company per account, its own postings and the people who applied to them. */
#[Layout('layouts.app')]
class Dashboard extends Component
{
    public string $name = '';
    public string $website = '';
    public string $industry = '';
    public string $country = '';
    public string $city = '';
    public string $about = '';

    public function createCompany(): void
    {
        $this->validate([
            'name' => ['required', 'string', 'min:2', 'max:190'],
            'website' => ['nullable', 'url', 'max:255'],
            'industry' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'about' => ['nullable', 'string', 'max:4000'],
        ]);

        $user = Auth::user();
        if (EmployerAccess::companyFor($user)) {
            $this->addError('name', __('This account already has a company.'));

            return;
        }

        $norm = Normalizer::company($this->name);
        if (Company::where('normalized_name', $norm)->exists()) {
            $this->addError('name', __('A company with this name is already in the directory. Ask an administrator to attach your account to it instead of creating a duplicate.'));

            return;
        }

        $company = Company::create([
            'name' => mb_substr(trim($this->name), 0, 190), 'normalized_name' => $norm,
            'website' => $this->website ?: null, 'industry' => $this->industry ?: null,
            'country' => $this->country ?: null, 'city' => $this->city ?: null, 'about' => $this->about ?: null,
            'owner_user_id' => $user->id, 'claimed_at' => now(), 'discovery_source' => 'employer',
        ]);
        EmployerMember::create(['company_id' => $company->id, 'user_id' => $user->id, 'role' => 'owner']);

        $this->reset(['name', 'website', 'industry', 'country', 'city', 'about']);
        session()->flash('employer-ok', __('Company created. You can post a job now.'));
    }

    public function render()
    {
        $user = Auth::user();
        $company = EmployerAccess::companyFor($user);
        $jobs = $company
            ? Job::where('company_id', $company->id)->whereNotNull('posted_by_user_id')->orderByDesc('id')->limit(50)->get()
            : collect();
        $jobIds = $jobs->pluck('id');
        $applications = $jobIds->isEmpty() ? collect() : Application::whereIn('job_id', $jobIds)->orderByDesc('id')->limit(50)->get();

        return view('livewire.employer.dashboard', [
            'company' => $company,
            'jobs' => $jobs,
            'activeJobs' => $jobs->where('status', 'active')->count(),
            'applications' => $applications,
            'applicantCount' => $applications->count(),
            'canManage' => $company ? EmployerAccess::canManage($user, $company) : false,
        ]);
    }
}

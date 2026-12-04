<?php

namespace App\Livewire\Employer;

use App\Models\Application;
use App\Models\Job;
use App\Services\Employer\EmployerAccess;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** People who tracked one of this company's own postings. Read-only: nothing is sent to the candidate from here. */
#[Layout('layouts.app')]
class Applicants extends Component
{
    public function mount()
    {
        $company = EmployerAccess::companyFor(Auth::user());
        if (! EmployerAccess::canManage(Auth::user(), $company)) {
            return redirect()->route('employer.dashboard');
        }
    }

    public function render()
    {
        $company = EmployerAccess::companyFor(Auth::user());
        abort_unless(EmployerAccess::canManage(Auth::user(), $company), 403);

        $jobIds = Job::where('company_id', $company->id)->whereNotNull('posted_by_user_id')->pluck('id');
        $rows = $jobIds->isEmpty() ? collect() : Application::whereIn('job_id', $jobIds)->with(['job:id,title', 'user:id,name,profile_slug,profile_public'])->orderByDesc('id')->limit(200)->get();

        return view('livewire.employer.applicants', ['company' => $company, 'rows' => $rows]);
    }
}

<?php

namespace App\Livewire\Employer;

use App\Models\Job;
use App\Services\Employer\EmployerAccess;
use App\Services\Jobs\HtmlSanitizer;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Employer job postings. Only the company that owns a post can change it. */
#[Layout('layouts.app')]
class Jobs extends Component
{
    public ?int $editingId = null;
    public string $title = '';
    public string $location = '';
    public string $workplace_type = 'onsite';
    public string $employment_type = 'full_time';
    public string $description = '';
    public string $application_url = '';
    public ?int $salary_min = null;
    public ?int $salary_max = null;
    public string $salary_currency = 'USD';

    public function post(): void
    {
        $company = EmployerAccess::companyFor(Auth::user());
        abort_unless(EmployerAccess::canManage(Auth::user(), $company), 403);

        $this->validate([
            'title' => ['required', 'string', 'min:3', 'max:190'],
            'location' => ['nullable', 'string', 'max:190'],
            'workplace_type' => ['required', 'in:onsite,remote,hybrid'],
            'employment_type' => ['required', 'in:full_time,part_time,contract,internship,freelance'],
            'description' => ['required', 'string', 'min:40', 'max:20000'],
            'application_url' => ['required', 'url', 'max:255'],
            'salary_min' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'salary_max' => ['nullable', 'integer', 'min:0', 'max:100000000', 'gte:salary_min'],
            'salary_currency' => ['required', 'string', 'size:3'],
        ]);

        $fields = [
            'title' => trim($this->title),
            'normalized_title' => mb_strtolower(trim($this->title)),
            'location' => $this->location ?: null,
            'workplace_type' => $this->workplace_type,
            'employment_type' => $this->employment_type,
            'description' => HtmlSanitizer::clean($this->description),
            'application_url' => $this->application_url,
            'salary_min' => $this->salary_min, 'salary_max' => $this->salary_max,
            'salary_currency' => strtoupper($this->salary_currency),
        ];

        if ($this->editingId) {
            // Same row, same id: applications, saves and history stay attached. Status and publish date are left alone.
            $job = Job::where('company_id', $company->id)->whereNotNull('posted_by_user_id')->findOrFail($this->editingId);
            $job->update($fields);
            $this->cancelEdit();
            session()->flash('employer-ok', __('Saved. The posting is updated.'));

            return;
        }

        Job::create($fields + [
            'company_id' => $company->id,
            'company_name' => $company->name,
            'fingerprint' => hash('sha256', 'employer|'.$company->id.'|'.mb_strtolower(trim($this->title)).'|'.now()->timestamp),
            'status' => 'active', 'published_at' => now(), 'first_discovered_at' => now(), 'last_seen_at' => now(),
            'posted_by_user_id' => Auth::id(),
        ]);

        $this->reset(['title', 'location', 'description', 'application_url', 'salary_min', 'salary_max']);
        session()->flash('employer-ok', __('Posted. It is live on the public jobs page now.'));
    }

    public function startEdit(int $jobId): void
    {
        $company = EmployerAccess::companyFor(Auth::user());
        abort_unless(EmployerAccess::canManage(Auth::user(), $company), 403);
        $j = Job::where('company_id', $company->id)->whereNotNull('posted_by_user_id')->findOrFail($jobId);
        $this->editingId = $j->id;
        $this->title = (string) $j->title; $this->location = (string) $j->location;
        $this->workplace_type = (string) ($j->workplace_type ?: 'onsite'); $this->employment_type = (string) ($j->employment_type ?: 'full_time');
        $this->description = (string) $j->description; $this->application_url = (string) $j->application_url;
        $this->salary_min = $j->salary_min ? (int) $j->salary_min : null; $this->salary_max = $j->salary_max ? (int) $j->salary_max : null;
        $this->salary_currency = (string) ($j->salary_currency ?: 'USD');
    }

    public function cancelEdit(): void
    {
        $this->reset(['editingId', 'title', 'location', 'description', 'application_url', 'salary_min', 'salary_max']);
        $this->resetValidation();
    }

    public function toggleStatus(int $jobId): void
    {
        $company = EmployerAccess::companyFor(Auth::user());
        abort_unless(EmployerAccess::canManage(Auth::user(), $company), 403);
        $job = Job::where('company_id', $company->id)->where('posted_by_user_id', '!=', null)->findOrFail($jobId);
        $job->status = $job->status === 'active' ? 'closed' : 'active';
        $job->save();
    }

    public function render()
    {
        $company = EmployerAccess::companyFor(Auth::user());

        return view('livewire.employer.jobs', [
            'company' => $company,
            'jobs' => $company ? Job::where('company_id', $company->id)->whereNotNull('posted_by_user_id')->orderByDesc('id')->limit(50)->get() : collect(),
        ]);
    }
}

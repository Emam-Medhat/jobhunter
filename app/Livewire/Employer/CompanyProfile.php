<?php

namespace App\Livewire\Employer;

use App\Services\Employer\EmployerAccess;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class CompanyProfile extends Component
{
    public string $about = '';
    public string $website = '';
    public string $careers_url = '';
    public string $industry = '';
    public string $country = '';
    public string $city = '';
    public ?int $employee_count = null;
    public bool $saved = false;

    public function mount(): void
    {
        $company = EmployerAccess::companyFor(Auth::user());
        abort_unless(EmployerAccess::canManage(Auth::user(), $company), 403);
        $this->about = (string) $company->about;
        $this->website = (string) $company->website;
        $this->careers_url = (string) $company->careers_url;
        $this->industry = (string) $company->industry;
        $this->country = (string) $company->country;
        $this->city = (string) $company->city;
        $this->employee_count = $company->employee_count;
    }

    public function save(): void
    {
        $company = EmployerAccess::companyFor(Auth::user());
        abort_unless(EmployerAccess::canManage(Auth::user(), $company), 403);

        $this->validate([
            'about' => ['nullable', 'string', 'max:4000'],
            'website' => ['nullable', 'url', 'max:255'],
            'careers_url' => ['nullable', 'url', 'max:255'],
            'industry' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'employee_count' => ['nullable', 'integer', 'min:1', 'max:10000000'],
        ]);

        $company->update([
            'about' => $this->about ?: null, 'website' => $this->website ?: null, 'careers_url' => $this->careers_url ?: null,
            'industry' => $this->industry ?: null, 'country' => $this->country ?: null, 'city' => $this->city ?: null,
            'employee_count' => $this->employee_count,
        ]);

        $this->saved = true;
    }

    public function render()
    {
        return view('livewire.employer.company-profile', ['company' => EmployerAccess::companyFor(Auth::user())]);
    }
}

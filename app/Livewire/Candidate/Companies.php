<?php

namespace App\Livewire\Candidate;

use App\Models\Company;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Companies extends Component
{
    public string $q = '';
    public string $view = 'hiring';   // hiring = companies with open jobs; all = everything we know, including discovered companies

    public function render()
    {
        $rows = Company::query()
            ->withCount(['jobs' => fn ($j) => $j->where('status', 'active')])
            ->when($this->view === 'hiring', fn ($x) => $x->has('jobs', '>', 0)->whereHas('jobs', fn ($j) => $j->where('status', 'active')))
            ->when($this->q !== '', fn ($x) => $x->where('name', 'like', '%'.str_replace(['%', '_'], '', $this->q).'%'))
            ->orderByDesc('jobs_count')->orderBy('name')
            ->limit(200)->get();

        return view('livewire.candidate.companies', ['rows' => $rows]);
    }
}

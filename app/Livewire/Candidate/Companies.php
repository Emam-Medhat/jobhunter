<?php

namespace App\Livewire\Candidate;

use App\Models\Company;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Companies extends Component
{
    public string $q = '';

    public function render()
    {
        $rows = Company::query()
            ->withCount(['jobs' => fn ($j) => $j->where('status', 'active')])
            ->when($this->q !== '', fn ($x) => $x->where('name', 'like', '%'.str_replace(['%', '_'], '', $this->q).'%'))
            ->orderByDesc('jobs_count')->orderBy('name')
            ->limit(200)->get();

        return view('livewire.candidate.companies', ['rows' => $rows]);
    }
}

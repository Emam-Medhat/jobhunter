<?php

namespace App\Livewire\Candidate;

use App\Models\Job;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class Jobs extends Component
{
    use WithPagination;

    #[Url]
    public string $q = '';

    public function updatingQ(): void { $this->resetPage(); }

    public function render()
    {
        $jobs = Job::where('status', 'active')
            ->with(['records.source'])
            ->when(trim($this->q) !== '', fn ($q) => $q->where(fn ($w) => $w->where('title', 'like', '%'.trim($this->q).'%')->orWhere('company_name', 'like', '%'.trim($this->q).'%')))
            ->orderByDesc('published_at')->paginate(20);

        return view('livewire.candidate.jobs', ['jobs' => $jobs]);
    }
}

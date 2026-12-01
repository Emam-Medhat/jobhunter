<?php

namespace App\Livewire\Admin;

use App\Models\Job;
use App\Models\SourceJobRecord;
use App\Services\Sources\MergeReverser;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Merges extends Component
{
    public ?string $message = null;

    public function separate(int $recordId): void
    {
        abort_unless(auth()->user()->can('jobs.manage'), 403);
        try {
            app(MergeReverser::class)->separate(SourceJobRecord::findOrFail($recordId), auth()->id());
            $this->message = 'Record separated into its own job. Nothing was deleted.';
        } catch (\DomainException $e) {
            $this->message = $e->getMessage();
        }
    }

    public function render()
    {
        abort_unless(auth()->user()->can('jobs.manage'), 403);
        $jobs = Job::has('records', '>=', 2)->with('records.source')->latest('id')->limit(50)->get();

        return view('livewire.admin.merges', ['jobs' => $jobs]);
    }
}

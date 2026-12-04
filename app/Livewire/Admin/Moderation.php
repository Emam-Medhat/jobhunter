<?php

namespace App\Livewire\Admin;

use App\Models\ContentReport;
use App\Services\Moderation\Moderation as ModerationService;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Phase MOD1: the report queue. Staff only; every action writes an audit row. */
#[Layout('layouts.app')]
class Moderation extends Component
{
    public string $status = 'open';
    public string $note = '';
    public ?string $message = null;

    private function guard(): void
    {
        abort_unless(Auth::user()?->isStaff(), 403);
    }

    public function hide(int $id): void
    {
        $this->guard();
        ModerationService::hide(ContentReport::findOrFail($id), Auth::user(), $this->note ?: null);
        $this->message = __('Content hidden and the report closed.');
    }

    public function delete(int $id): void
    {
        $this->guard();
        ModerationService::delete(ContentReport::findOrFail($id), Auth::user(), $this->note ?: null);
        $this->message = __('Content deleted and the report closed.');
    }

    public function dismiss(int $id): void
    {
        $this->guard();
        ModerationService::dismiss(ContentReport::findOrFail($id), Auth::user(), $this->note ?: null);
        $this->message = __('Report dismissed; the content stays.');
    }

    public function render()
    {
        $this->guard();
        $q = ContentReport::with('reporter:id,name,email')->orderBy('id');
        $q = $this->status === 'all' ? $q : $q->where('status', $this->status);

        return view('livewire.admin.moderation', [
            'reports' => $q->limit(50)->get(),
            'openCount' => ModerationService::openCount(),
        ]);
    }
}

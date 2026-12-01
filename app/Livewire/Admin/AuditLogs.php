<?php

namespace App\Livewire\Admin;

use App\Models\AuditLog;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

#[Layout('layouts.app')]
class AuditLogs extends Component
{
    use WithPagination;

    public function render()
    {
        abort_unless(auth()->user()->can('audit.view'), 403);

        return view('livewire.admin.audit-logs', ['logs' => AuditLog::with('actor:id,name,email')->latest('id')->paginate(30)]);
    }
}

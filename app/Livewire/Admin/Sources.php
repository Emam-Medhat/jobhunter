<?php

namespace App\Livewire\Admin;

use App\Models\Source;
use App\Services\AuditLogger;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Sources extends Component
{
    public ?string $message = null;

    public function toggle(int $id): void
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);
        $source = Source::findOrFail($id);
        if (! $source->enabled) {
            if ($blocker = $source->enableBlocker()) {
                $this->message = "{$source->name} cannot be enabled: {$blocker}";

                return;
            }
        }
        $source->forceFill(['enabled' => ! $source->enabled])->save();
        AuditLogger::log($source->enabled ? 'source.enabled' : 'source.disabled', $source, ['key' => $source->key]);
        $this->message = $source->name.($source->enabled ? ' enabled.' : ' disabled.');
    }

    public function render()
    {
        abort_unless(auth()->user()->can('sources.manage'), 403);

        return view('livewire.admin.sources', ['sources' => Source::orderBy('id')->get()]);
    }
}

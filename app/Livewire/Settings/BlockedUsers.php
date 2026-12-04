<?php

namespace App\Livewire\Settings;

use App\Models\UserBlock;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Phase BLK1: the people you blocked, and the way back. */
#[Layout('layouts.app')]
class BlockedUsers extends Component
{
    public ?string $message = null;

    public function unblock(int $id): void
    {
        // Scoped to the signed-in user: someone else's block id is a 404.
        $block = UserBlock::where('blocker_id', Auth::id())->whereKey($id)->firstOrFail();
        $block->delete();
        AuditLogger::log('user.unblocked', $block->blocked);
        $this->message = __('Unblocked.');
    }

    public function render()
    {
        return view('livewire.settings.blocked-users', [
            'blocks' => UserBlock::where('blocker_id', Auth::id())->with('blocked.candidateProfile')->latest()->limit(200)->get(),
        ]);
    }
}

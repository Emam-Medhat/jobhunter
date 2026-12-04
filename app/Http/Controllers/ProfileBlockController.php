<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\UserBlock;
use App\Services\AuditLogger;
use Illuminate\Http\Request;

/** Phase BLK1: block and unblock a person from their public profile. */
class ProfileBlockController extends Controller
{
    private function target(string $slug): User
    {
        $user = User::query()->where('profile_slug', $slug)->where('profile_public', true)->first();
        abort_unless($user, 404);                       // a private profile never confirms it exists.
        abort_if($user->id === auth()->id(), 403);      // you cannot block yourself.

        return $user;
    }

    public function store(Request $request, string $slug)
    {
        $target = $this->target($slug);

        UserBlock::firstOrCreate(
            ['blocker_id' => auth()->id(), 'blocked_id' => $target->id],
            ['reason' => $request->filled('reason') ? mb_substr((string) $request->input('reason'), 0, 200) : null]
        );
        AuditLogger::log('user.blocked', $target);

        return back()->with('ok', __('Blocked. You will not see each other\'s posts, and neither of you can send the other a message.'));
    }

    public function destroy(string $slug)
    {
        $target = $this->target($slug);
        UserBlock::where('blocker_id', auth()->id())->where('blocked_id', $target->id)->delete();
        AuditLogger::log('user.unblocked', $target);

        return back()->with('ok', __('Unblocked.'));
    }
}

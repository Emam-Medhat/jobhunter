<?php

namespace App\Livewire\Settings;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.app')]
class Privacy extends Component
{
    public string $password = '';

    /** Personal data export (GDPR Art. 15/20). Contains only the signed-in user's own data. */
    public static function exportFor(User $user): array
    {
        $user->load(['profile', 'candidateProfile.preferences', 'candidateProfile.skills', 'candidateProfile.experiences',
            'candidateProfile.educations', 'candidateProfile.certifications', 'candidateProfile.languages']);

        return [
            'exported_at' => now()->toIso8601String(),
            'account' => $user->only(['name', 'email', 'email_verified_at', 'created_at']),
            'settings' => $user->profile?->only(['phone', 'locale', 'timezone']),
            'candidate_profile' => $user->candidateProfile?->toArray(),
            'job_states' => \App\Models\JobUserState::where('user_id', $user->id)->get(['job_id', 'saved', 'favorite', 'applied_at', 'created_at'])->toArray(),
            'cvs' => \App\Models\Cv::where('user_id', $user->id)->get(['version', 'label', 'original_name', 'mime', 'size_bytes', 'is_default', 'created_at'])->toArray(),
        ];
    }

    public function export()
    {
        AuditLogger::log('user.data_exported', Auth::user());
        $data = self::exportFor(Auth::user());

        return response()->streamDownload(
            fn () => print(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)),
            'my-data-'.now()->format('Ymd').'.json',
            ['Content-Type' => 'application/json']
        );
    }

    public function deleteAccount()
    {
        $this->validate(['password' => 'required']);
        $user = Auth::user();
        if (! Hash::check($this->password, $user->password)) {
            $this->addError('password', 'Wrong password.');
            return;
        }
        if ($user->hasRole(User::ROLE_SUPER_ADMIN) && User::role(User::ROLE_SUPER_ADMIN)->count() <= 1) {
            $this->addError('password', 'The last super admin cannot delete their account.');
            return;
        }

        $id = $user->id;
        // Log out first: logging out after the delete would re-save (re-insert) the removed user row.
        Auth::logout();
        session()->invalidate();
        session()->regenerateToken();

        \App\Services\Cv\CvStore::purgeAllFor($id);   // files first: the row cascade cannot delete them
        DB::transaction(function () use ($user, $id) {
            // The audit entry keeps only the numeric id; its actor link is nulled by the FK when the user row goes.
            AuditLogger::log('user.account_deleted', null, ['deleted_user_id' => $id]);
            // Hard delete: profile data cascades away.
            $user->forceDelete();
        });

        return redirect()->route('home');
    }

    public function render()
    {
        return view('livewire.settings.privacy');
    }
}

<?php

namespace App\Livewire\Admin;

use App\Models\EmployerVerification;
use App\Notifications\VerificationDecided;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Phase EV1: the employer verification queue. Staff only, and the only place companies.verified_at is set. */
#[Layout('layouts.app')]
class Verifications extends Component
{
    public string $note = '';
    public ?string $message = null;

    private function guard(): void
    {
        abort_unless(Auth::user()?->isStaff(), 403);
    }

    private function pending(int $id): EmployerVerification
    {
        $this->guard();

        return EmployerVerification::where('status', EmployerVerification::PENDING)->findOrFail($id);
    }

    public function approve(int $id): void
    {
        $request = $this->pending($id);
        $request->decide(Auth::user(), true, $this->note ?: null);
        AuditLogger::log('employer.verification_approved', $request->company);
        $request->requester?->notify(new VerificationDecided($request->company->name, true, $request->admin_note));
        $this->reset('note');
        $this->message = __('Approved. The company now shows the verified badge.');
    }

    public function reject(int $id): void
    {
        $request = $this->pending($id);
        $request->decide(Auth::user(), false, $this->note ?: null);
        AuditLogger::log('employer.verification_rejected', $request->company);
        $request->requester?->notify(new VerificationDecided($request->company->name, false, $request->admin_note));
        $this->reset('note');
        $this->message = __('Rejected. The company is not verified and the employer sees why.');
    }

    public function render()
    {
        $this->guard();

        return view('livewire.admin.verifications', [
            'pending' => EmployerVerification::with(['company', 'requester'])->where('status', EmployerVerification::PENDING)->orderBy('id')->get(),
            'decided' => EmployerVerification::with(['company', 'reviewer'])->where('status', '!=', EmployerVerification::PENDING)->orderByDesc('reviewed_at')->limit(10)->get(),
        ]);
    }
}

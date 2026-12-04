<?php

namespace App\Livewire\Candidate;

use App\Models\Cv;
use App\Services\AuditLogger;
use App\Services\Cv\CvStore;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class Cvs extends Component
{
    use WithFileUploads;

    public $file = null;
    public string $label = '';
    public ?string $message = null;

    /** Every lookup is scoped to the signed-in user: someone else's id is simply "not found". */
    private function mine(int $id): Cv
    {
        return Cv::where('user_id', Auth::id())->findOrFail($id);
    }

    public function saveCv(): void
    {
        $this->resetErrorBag();
        $this->validate(['file' => 'required|file|max:5120', 'label' => 'nullable|string|max:120']);
        $max = \App\Services\Billing\Billing::maxCvs(Auth::user());
        if (Cv::where('user_id', Auth::id())->count() >= $max) {
            $this->addError('file', "Your plan allows up to {$max} CVs.");
            return;
        }
        $cv = CvStore::store(Auth::user(), $this->file, $this->label ?: null);
        AuditLogger::log('cv.uploaded', Auth::user(), ['cv_id' => $cv->id, 'version' => $cv->version]);
        $this->reset(['file', 'label']);
        \App\Services\Matching\MatchService::refreshQuietly(Auth::user());
        $this->message = 'CV uploaded as version '.$cv->version.'.';
    }

    public function makeDefault(int $id): void
    {
        CvStore::makeDefault($this->mine($id));
        \App\Services\Matching\MatchService::refreshQuietly(Auth::user());
        $this->message = 'Default CV updated.';
    }

    public function delete(int $id): void
    {
        $cv = $this->mine($id);
        CvStore::delete($cv);
        AuditLogger::log('cv.deleted', Auth::user(), ['cv_id' => $id]);
        \App\Services\Matching\MatchService::refreshQuietly(Auth::user());
        $this->message = 'CV permanently deleted.';
    }

    public function render()
    {
        return view('livewire.candidate.cvs', ['cvs' => Cv::where('user_id', Auth::id())->orderByDesc('version')->get()]);
    }
}

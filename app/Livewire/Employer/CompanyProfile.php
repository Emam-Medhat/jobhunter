<?php

namespace App\Livewire\Employer;

use App\Models\EmployerVerification;
use App\Services\AuditLogger;
use App\Services\Employer\EmployerAccess;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithFileUploads;

#[Layout('layouts.app')]
class CompanyProfile extends Component
{
    use WithFileUploads {
        _uploadErrored as private livewireUploadErrored;
    }

    public string $tagline = '';
    public string $about = '';
    public string $specialties_text = '';
    public string $website = '';
    public string $careers_url = '';
    public string $industry = '';
    public string $country = '';
    public string $city = '';
    public ?int $employee_count = null;
    public ?int $founded_year = null;
    public $logo = null;
    public $cover = null;
    public bool $saved = false;
    public string $post_body = '';
    public array $post_media = [];
    public ?string $postMessage = null;
    public string $verificationMessage = '';
    public ?string $verificationNote = null;

    /**
     * Livewire builds an upload error from its own "files.0" field and swaps in the property name, so the
     * employer would read "The post_media.0 field must not be greater than ...". Name it in words first.
     */
    public function _uploadErrored($name, $errorsInJson, $isMultiple)
    {
        if ($name === 'post_media' && ! is_null($errorsInJson)) {
            $decoded = json_decode($errorsInJson, true);
            if (isset($decoded['errors']) && is_array($decoded['errors'])) {
                foreach ($decoded['errors'] as $key => $messages) {
                    $decoded['errors'][$key] = array_map(
                        fn ($m) => str_ireplace(['files.0', 'files.'], __('attachment'), (string) $m),
                        (array) $messages
                    );
                }
                $errorsInJson = json_encode($decoded);
            }
        }

        $this->livewireUploadErrored($name, $errorsInJson, $isMultiple);
    }

    private function company()
    {
        $company = EmployerAccess::companyFor(Auth::user());
        abort_unless(EmployerAccess::canManage(Auth::user(), $company), 403);

        return $company;
    }

    public function mount(): void
    {
        $company = $this->company();
        $this->tagline = (string) $company->tagline;
        $this->about = (string) $company->about;
        $this->specialties_text = implode(', ', $company->specialties ?? []);
        $this->website = (string) $company->website;
        $this->careers_url = (string) $company->careers_url;
        $this->industry = (string) $company->industry;
        $this->country = (string) $company->country;
        $this->city = (string) $company->city;
        $this->employee_count = $company->employee_count;
        $this->founded_year = $company->founded_year;
    }

    public function save(): void
    {
        $company = $this->company();

        $this->validate([
            'tagline' => ['nullable', 'string', 'max:190'],
            'about' => ['nullable', 'string', 'max:4000'],
            'specialties_text' => ['nullable', 'string', 'max:600'],
            'website' => ['nullable', 'url', 'max:255'],
            'careers_url' => ['nullable', 'url', 'max:255'],
            'industry' => ['nullable', 'string', 'max:120'],
            'country' => ['nullable', 'string', 'max:80'],
            'city' => ['nullable', 'string', 'max:80'],
            'employee_count' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'founded_year' => ['nullable', 'integer', 'min:1800', 'max:2100'],
            'logo' => 'nullable|image|mimes:jpeg,png,webp|max:2048',
            'cover' => 'nullable|image|mimes:jpeg,png,webp|max:4096',
        ]);

        $specialties = collect(explode(',', $this->specialties_text))
            ->map(fn ($s) => trim($s))->filter()->unique(fn ($s) => mb_strtolower($s))->take(20)->values()->all();

        // Show what was actually stored, so a dropped duplicate disappears from the box too.
        $this->specialties_text = implode(', ', $specialties);

        $company->update([
            'tagline' => $this->tagline ?: null,
            'about' => $this->about ?: null,
            'specialties' => $specialties ?: null,
            'website' => $this->website ?: null,
            'careers_url' => $this->careers_url ?: null,
            'industry' => $this->industry ?: null,
            'country' => $this->country ?: null,
            'city' => $this->city ?: null,
            'employee_count' => $this->employee_count,
            'founded_year' => $this->founded_year,
        ]);

        foreach (['logo' => 'companies/logos', 'cover' => 'companies/covers'] as $prop => $dir) {
            if (! $this->{$prop}) {
                continue;
            }
            \App\Services\Media\ImageGuard::assertSafe($this->{$prop}, $prop);
            $old = $company->{$prop.'_path'};
            $path = $this->{$prop}->store($dir.'/'.$company->id, 'public');
            $company->forceFill([$prop.'_path' => $path])->save();
            if ($old && $old !== $path) {
                Storage::disk('public')->delete($old);
            }
        }

        $this->reset(['logo', 'cover']);
        $this->saved = true;
    }

    public function removeImage(string $which): void
    {
        abort_unless(in_array($which, ['logo', 'cover'], true), 404);
        $company = $this->company();
        $old = $company->{$which.'_path'};
        $company->forceFill([$which.'_path' => null])->save();
        if ($old) {
            Storage::disk('public')->delete($old);
        }
        $this->saved = true;
    }

    /** Phase C2: publish a post as the company. Public, and shown on the company page's Posts tab. */
    public function publishPost(): void
    {
        $company = $this->company();
        $this->validate([
            'post_body' => ['required', 'string', 'max:3000'],
            'post_media' => 'array|max:4',
            'post_media.*' => 'file|max:25600',
        ]);

        $post = \App\Models\Post::create([
            'user_id' => Auth::id(),
            'company_id' => $company->id,
            'body' => trim($this->post_body),
            'visibility' => \App\Models\Post::PUBLIC,
        ]);

        try {
            $count = \App\Services\Media\PostMediaStore::attach($post, Auth::user(), $this->post_media);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $post->delete();
            throw $e;
        }

        $this->reset('post_body', 'post_media');
        $this->postMessage = $count > 0
            ? trans_choice('Published with :count attachment. It is on your company page now.|Published with :count attachments. It is on your company page now.', $count, ['count' => $count])
            : __('Published. It is on your company page now.');
    }

    public function deletePost(int $postId): void
    {
        $company = $this->company();
        $post = \App\Models\Post::companyPosts()->where('company_id', $company->id)->findOrFail($postId);
        \App\Services\Media\PostMediaStore::purge($post);
        $post->delete();
        $this->postMessage = __('Post deleted.');
    }

    /** Phase EV1: ask an admin to verify this company. One open request at a time. */
    public function requestVerification(): void
    {
        $company = $this->company();

        if ($company->isVerified()) {
            $this->verificationNote = __('This company is already verified.');

            return;
        }
        if (EmployerVerification::openFor($company->id)) {
            $this->verificationNote = __('A request is already waiting for review.');

            return;
        }

        $this->validate(['verificationMessage' => 'nullable|string|max:1000']);

        EmployerVerification::create([
            'company_id' => $company->id,
            'requested_by' => Auth::id(),
            'status' => EmployerVerification::PENDING,
            'message' => $this->verificationMessage !== '' ? $this->verificationMessage : null,
        ]);
        AuditLogger::log('employer.verification_requested', $company);

        $this->reset('verificationMessage');
        $this->verificationNote = __('Request sent. An admin reviews it before the badge appears.');
    }

    public function render()
    {
        $company = EmployerAccess::companyFor(Auth::user());

        // A failed upload never reaches an updated hook, so drop the old "Published." line here instead.
        if ($this->getErrorBag()->isNotEmpty()) {
            $this->postMessage = null;
        }

        return view('livewire.employer.company-profile', [
            'company' => $company,
            'logoUrl' => $company?->logo_path ? Storage::disk('public')->url($company->logo_path) : null,
            'coverUrl' => $company?->cover_path ? Storage::disk('public')->url($company->cover_path) : null,
            'verification' => $company ? EmployerVerification::where('company_id', $company->id)->latest()->first() : null,
            'companyPosts' => $company
                ? \App\Models\Post::companyPosts()->where('company_id', $company->id)->with('media')->latest()->limit(10)->get()
                : collect(),
        ]);
    }
}

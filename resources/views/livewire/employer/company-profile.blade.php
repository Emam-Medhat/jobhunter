<div class="emp">
    <header class="page-head">
        <div>
            <h1>{{ __('Company profile') }}</h1>
            <p class="muted">{{ $company?->name }} &middot; <a href="{{ $company ? route('companies.show', $company) : '#' }}">{{ __('View the public page') }}</a></p>
        </div>
    </header>
    @if($saved)<p class="ok" data-testid="company-saved">{{ __('Saved.') }}</p>@endif
    <form wire:submit="save" class="pf-card" data-testid="employer-company-form">
        <div class="pf-media">
            <figure>
                <figcaption>{{ __('Logo (square, JPEG/PNG/WebP, up to 2 MB)') }}</figcaption>
                @if($logo && $logo->isPreviewable())<img src="{{ $logo->temporaryUrl() }}" alt="">
                @elseif($logoUrl)<img src="{{ $logoUrl }}" alt="{{ __('Current logo') }}" data-testid="logo-current">@endif
                <input type="file" wire:model="logo" accept="image/jpeg,image/png,image/webp" data-testid="logo-input">
                @error('logo')<p class="err">{{ $message }}</p>@enderror
                @if($logoUrl)<button type="button" class="link" wire:click="removeImage('logo')">{{ __('Remove logo') }}</button>@endif
            </figure>
            <figure class="cover">
                <figcaption>{{ __('Cover image (up to 4 MB)') }}</figcaption>
                @if($cover && $cover->isPreviewable())<img src="{{ $cover->temporaryUrl() }}" alt="">
                @elseif($coverUrl)<img src="{{ $coverUrl }}" alt="{{ __('Current cover') }}" data-testid="cover-current">@endif
                <input type="file" wire:model="cover" accept="image/jpeg,image/png,image/webp" data-testid="cover-input">
                @error('cover')<p class="err">{{ $message }}</p>@enderror
                @if($coverUrl)<button type="button" class="link" wire:click="removeImage('cover')">{{ __('Remove cover') }}</button>@endif
            </figure>
        </div>
        <label>{{ __('Tagline') }} <input type="text" wire:model="tagline" maxlength="190" placeholder="{{ __('One line under the company name') }}" data-testid="tagline-input"></label>
        <div class="grid">
            <label>{{ __('Website') }} <input type="url" wire:model="website"></label>
            <label>{{ __('Careers page') }} <input type="url" wire:model="careers_url"></label>
            <label>{{ __('Industry') }} <input type="text" wire:model="industry"></label>
            <label>{{ __('Country') }} <input type="text" wire:model="country"></label>
            <label>{{ __('City') }} <input type="text" wire:model="city"></label>
            <label>{{ __('Employees') }} <input type="number" min="1" wire:model="employee_count"></label>
            <label>{{ __('Founded') }} <input type="number" min="1800" max="2100" wire:model="founded_year"></label>
        </div>
        <label>{{ __('About the company') }} <textarea wire:model="about" rows="6"></textarea></label>
        <label>{{ __('Specialties (comma separated)') }} <input type="text" wire:model="specialties_text" placeholder="{{ __('Payments, Logistics, Cloud') }}" data-testid="specialties-input"></label>
        <button class="btn" type="submit">{{ __('Save company profile') }}</button>
    </form>
    <section class="card" data-testid="employer-verification" style="margin-top:16px">
        <h2>{{ __('Verification') }}</h2>
        @if($company?->isVerified())
            <p data-testid="verification-verified"><span class="badge ok"><x-icon name="check"/>{{ __('Verified') }}</span>
                <span class="muted">{{ __('Approved by an admin on :date.', ['date' => $company->verified_at?->format('Y-m-d')]) }}</span></p>
        @elseif($verification && $verification->status === 'pending')
            <p class="muted" data-testid="verification-pending">{{ __('Your request is waiting for an admin to review it.') }}</p>
            @if($verification->message)<p class="muted">&ldquo;{{ $verification->message }}&rdquo;</p>@endif
        @else
            @if($verification && $verification->status === 'rejected')
                <p class="muted" data-testid="verification-rejected">{{ __('Your last request was not approved.') }} @if($verification->admin_note){{ $verification->admin_note }}@endif</p>
            @endif
            <p class="muted">{{ __('Ask an admin to verify this company. The badge appears on your company page once a request is approved.') }}</p>
            <label>{{ __('Anything the reviewer should know? (optional)') }}
                <textarea rows="3" maxlength="1000" wire:model="verificationMessage" data-testid="verification-message"></textarea>
            </label>
            @error('verificationMessage')<p class="err">{{ $message }}</p>@enderror
            <button type="button" class="btn secondary" wire:click="requestVerification" data-testid="request-verification">{{ __('Request verification') }}</button>
        @endif
        @if($verificationNote)<p role="status" class="notice" data-testid="verification-note">{{ $verificationNote }}</p>@endif
    </section>

    <section class="card" data-testid="employer-posts" style="margin-top:16px">
        <h2>{{ __('Posts') }}</h2>
        @if($postMessage)<p role="status" class="notice" data-testid="employer-post-message">{{ $postMessage }}</p>@endif
        <label>{{ __('Write a post as this company') }}
            <textarea wire:model="post_body" rows="4" maxlength="3000" data-testid="employer-post-input" aria-label="{{ __('Post body') }}"></textarea>
        </label>
        @error('post_body')<p class="err">{{ $message }}</p>@enderror
        <label class="btn secondary sf-media-btn">{{ __('Add photos or video (optional)') }}
            <input type="file" class="sr-only" wire:model="post_media" multiple accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm,video/quicktime" data-testid="employer-post-media-input">
        </label>
        @error('media')<p class="err" data-testid="employer-post-media-error">{{ $message }}</p>@enderror
        @error('post_media.*')<p class="err" data-testid="employer-post-media-error">{{ $message }}</p>@enderror
        <p><button type="button" class="btn" wire:click="publishPost" data-testid="employer-post-submit">{{ __('Publish') }}</button></p>
        <div data-testid="employer-post-list">
            @forelse($companyPosts as $p)
                <article wire:key="employer-post-{{ $p->id }}" style="border-top:1px solid var(--line,#e5e7eb);padding:8px 0">
                    <p>{!! nl2br(e($p->body)) !!}</p>
                    @if($p->media->isNotEmpty())
                        <p class="muted">{{ trans_choice(':count attachment|:count attachments', $p->media->count(), ['count' => $p->media->count()]) }}</p>
                    @endif
                    <p class="muted">{{ \App\Support\Dates::format($p->created_at) }}</p>
                    <button type="button" class="link" wire:click="deletePost({{ $p->id }})" data-testid="employer-post-delete-{{ $p->id }}">{{ __('Delete') }}</button>
                </article>
            @empty
                <p class="muted">{{ __('No posts from this company yet.') }}</p>
            @endforelse
        </div>
    </section>
</div>

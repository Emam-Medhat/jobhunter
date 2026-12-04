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
</div>

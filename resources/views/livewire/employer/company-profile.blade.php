<div class="emp">
    <header class="page-head"><div><h1>{{ __('Company profile') }}</h1><p class="muted">{{ $company?->name }}</p></div></header>
    @if($saved)<p class="ok" data-testid="company-saved">{{ __('Saved.') }}</p>@endif
    <form wire:submit="save" class="pf-card" data-testid="employer-company-form">
        <div class="grid">
            <label>{{ __('Website') }} <input type="url" wire:model="website"></label>
            <label>{{ __('Careers page') }} <input type="url" wire:model="careers_url"></label>
            <label>{{ __('Industry') }} <input type="text" wire:model="industry"></label>
            <label>{{ __('Country') }} <input type="text" wire:model="country"></label>
            <label>{{ __('City') }} <input type="text" wire:model="city"></label>
            <label>{{ __('Employees') }} <input type="number" min="1" wire:model="employee_count"></label>
        </div>
        <label>{{ __('About the company') }} <textarea wire:model="about" rows="6"></textarea></label>
        <button class="btn" type="submit">{{ __('Save company profile') }}</button>
    </form>
</div>

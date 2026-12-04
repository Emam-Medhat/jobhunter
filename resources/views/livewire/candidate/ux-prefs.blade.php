<div>
    <h1>{{ __('Appearance') }}</h1>
    @if($message)<p role="status" class="notice" data-testid="ux-prefs-message">{{ $message }}</p>@endif
    <section class="card u-maxw-520" data-testid="ux-prefs">
        <form wire:submit="save">
            <label>{{ __('Theme') }}
                <select wire:model="theme" data-testid="theme-select">
                    <option value="system">{{ __('System') }}</option>
                    <option value="light">{{ __('Light') }}</option>
                    <option value="dark">{{ __('Dark') }}</option>
                </select>
            </label>
            <label>{{ __('Language') }}
                <select wire:model="locale" data-testid="locale-select">
                    <option value="en">{{ __('English') }}</option>
                    <option value="ar">العربية</option>
                </select>
            </label>
            <button type="submit">{{ __('Save preferences') }}</button>
            <p class="muted u-mt-06">{{ __('Theme applies immediately after saving. System follows your device setting.') }}</p>
        </form>
    </section>
</div>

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
            <label>{{ __('Time zone') }}
                <select wire:model="timezone" data-testid="timezone-select">
                    <option value="">{{ __('Not set: using the site zone (:zone)', ['zone' => config('app.timezone')]) }}</option>
                    @foreach(\DateTimeZone::listIdentifiers() as $z)<option value="{{ $z }}">{{ $z }}</option>@endforeach
                </select>
            </label>
            <p class="muted">{{ __('Times are stored in UTC and shown in this zone. Now: :now', ['now' => \App\Support\Dates::format(now())]) }}</p>
            <button type="submit">{{ __('Save preferences') }}</button>
            <p class="muted u-mt-06">{{ __('Theme applies immediately after saving. System follows your device setting.') }}</p>
        </form>
    </section>
</div>

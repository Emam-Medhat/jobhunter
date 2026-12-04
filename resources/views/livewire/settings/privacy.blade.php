<div>
    <h1>{{ __('Privacy and data') }}</h1>
    <section class="card"><h2>{{ __('Export my data') }}</h2><p class="muted">{{ __('Download a JSON copy of your account and profile.') }}</p>
        <button class="btn" wire:click="export" type="button">{{ __('Download my data') }}</button></section>
    <section class="card"><h2>{{ __('Blocked people') }}</h2>
        <p class="muted">{{ __('See who you blocked and unblock them.') }}</p>
        <a class="btn secondary" href="{{ route('settings.blocked') }}">{{ __('Manage blocked people') }}</a></section>
    <section class="card"><h2>{{ __('Delete my account') }}</h2>
        <p class="muted">{{ __('This permanently deletes your account and profile. It cannot be undone.') }}</p>
        <form wire:submit="deleteAccount" wire:confirm="Delete your account permanently?">
            <label>{{ __('Confirm with password') }} <input type="password" wire:model="password"></label>
            @error('password')<p class="err">{{ $message }}</p>@enderror
            <button class="btn danger" type="submit">{{ __('Delete account') }}</button></form></section>
</div>

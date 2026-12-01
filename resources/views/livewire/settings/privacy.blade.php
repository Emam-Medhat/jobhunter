<div>
    <h1>Privacy and data</h1>
    <section class="card"><h2>Export my data</h2><p class="muted">Download a JSON copy of your account and profile.</p>
        <button class="btn" wire:click="export" type="button">Download my data</button></section>
    <section class="card"><h2>Delete my account</h2>
        <p class="muted">This permanently deletes your account and profile. It cannot be undone.</p>
        <form wire:submit="deleteAccount" wire:confirm="Delete your account permanently?">
            <label>Confirm with password <input type="password" wire:model="password"></label>
            @error('password')<p class="err">{{ $message }}</p>@enderror
            <button class="btn danger" type="submit">Delete account</button></form></section>
</div>

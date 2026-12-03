<div>
    <h1>Security</h1>
    @if($message)<p class="ok">{{ $message }}</p>@endif
    <section class="card"><h2>Change password</h2>
        <form wire:submit="changePassword">
            <label>Current password <input type="password" wire:model="current_password" autocomplete="current-password"></label>
            @error('current_password')<p class="err">{{ $message }}</p>@enderror
            <label>New password <input type="password" wire:model="new_password" autocomplete="new-password"></label>
            @error('new_password')<p class="err">{{ $message }}</p>@enderror
            <label>Confirm <input type="password" wire:model="new_password_confirmation" autocomplete="new-password"></label>
            <button class="btn" type="submit">Update password</button>
        </form></section>
    <section class="card"><h2>Two-factor authentication (optional)</h2>
        @if($enabled)
            <p>Two-factor authentication is on.</p>
            <form wire:submit="disableTwoFactor"><label>Confirm with password <input type="password" wire:model="current_password"></label>
                <button class="btn danger" type="submit">Turn off</button></form>
        @elseif($pendingSecret)
            <p>Add this key to your authenticator app, then enter a code:</p>
            <p><code>{{ $pendingSecret }}</code></p>
            <p class="muted">Or use this setup link: <code>{{ $otpUri }}</code></p>
            <form wire:submit="confirmTwoFactor"><label>6-digit code <input type="text" inputmode="numeric" maxlength="6" wire:model="code"></label>
                @error('code')<p class="err">{{ $message }}</p>@enderror
                <button class="btn" type="submit">Confirm</button></form>
        @else
            <button class="btn" wire:click="startTwoFactor" type="button">Set up two-factor</button>
        @endif
    </section>
</div>

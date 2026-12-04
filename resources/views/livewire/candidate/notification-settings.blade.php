<div>
    <h1>Notification settings</h1>
    @if($message)<p role="status" class="notice" data-testid="notif-message">{{ $message }}</p>@endif
    <section class="card" data-testid="notif-settings">
        <label>Recommended jobs digest
            <select wire:model="matches_digest" aria-label="Recommended jobs digest">
                <option value="off">Off</option>
                <option value="daily">Daily</option>
                <option value="weekly">Weekly</option>
            </select>
        </label>
        <label class="inline"><input type="checkbox" wire:model="followup_reminders" aria-label="Follow-up reminders"> Remind me about due application follow-ups</label>
        <label class="inline"><input type="checkbox" wire:model="social_activity" data-testid="social-notif-toggle" aria-label="Likes, comments and connection requests"> Likes, comments and connection requests</label>
        <fieldset style="border:0;padding:0;margin-top:8px">
            <legend class="muted">Deliver by</legend>
            <label class="inline"><input type="checkbox" wire:model="channel_database" aria-label="On this site"> On this site</label>
            <label class="inline"><input type="checkbox" wire:model="channel_email" aria-label="Email"> Email</label>
            @if(config('mail.default') !== 'smtp')
                <p class="muted" data-testid="mail-log-note">Email is in test mode: messages are written to the server log, not delivered, until an email account is connected.</p>
            @endif
        </fieldset>
        <p><button type="button" wire:click="save" data-testid="save-notifications">Save</button></p>
    </section>
</div>

<div>
    <h1>{{ __('Notification settings') }}</h1>
    @if($message)<p role="status" class="notice" data-testid="notif-message">{{ $message }}</p>@endif
    <section class="card" data-testid="notif-settings">
        <label>{{ __('Recommended jobs digest') }}
            <select wire:model="matches_digest" aria-label="{{ __('Recommended jobs digest') }}">
                <option value="off">{{ __('Off') }}</option>
                <option value="daily">{{ __('Daily') }}</option>
                <option value="weekly">{{ __('Weekly') }}</option>
            </select>
        </label>
        <label class="inline"><input type="checkbox" wire:model="saved_search_matches" data-testid="saved-search-notif-toggle" aria-label="{{ __('Jobs that match my saved searches') }}"> {{ __('Jobs that match my saved searches') }}</label>
        <label class="inline"><input type="checkbox" wire:model="followup_reminders" data-testid="reminder-notif-toggle" aria-label="{{ __('Follow-up reminders') }}"> {{ __('Remind me about due application follow-ups') }}</label>
        <label class="inline"><input type="checkbox" wire:model="social_activity" data-testid="social-notif-toggle" aria-label="{{ __('Likes, comments and connection requests') }}"> {{ __('Likes, comments and connection requests') }}</label>
        <fieldset style="border:0;padding:0;margin-top:8px">
            <legend class="muted">{{ __('Deliver by') }}</legend>
            <label class="inline"><input type="checkbox" wire:model="channel_database" aria-label="{{ __('On this site') }}"> {{ __('On this site') }}</label>
            <label class="inline"><input type="checkbox" wire:model="channel_email" aria-label="{{ __('Email') }}"> {{ __('Email') }}</label>
            @if(config('mail.default') !== 'smtp')
                <p class="muted" data-testid="mail-log-note">{{ __('Email is in test mode: messages are written to the server log, not delivered, until an email account is connected.') }}</p>
            @endif
        </fieldset>
        <p><button type="button" wire:click="save" data-testid="save-notifications">{{ __('Save') }}</button></p>
    </section>
</div>

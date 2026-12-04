<div data-testid="inbox">
    <h1>{{ __('Messages') }}</h1>
    @if($message)<p role="status" class="notice" data-testid="inbox-message">{{ $message }}</p>@endif

    @if($threads->isEmpty())
        <p class="muted" data-testid="inbox-empty">{{ __('No conversations yet. Open a company page and use "Message the employer" to start one.') }}</p>
    @else
        <div class="msg-layout">
            <aside class="msg-list" data-testid="conv-list">
                @foreach($threads as $t)
                    <button type="button" wire:click="open({{ $t->id }})" @class(['msg-item', 'active' => $open && $open->id === $t->id]) data-testid="conv-{{ $t->id }}">
                        <strong>{{ $t->otherParty(auth()->user())?->displayName() ?? __('Unknown') }}</strong>
                        <span class="muted">{{ $t->company?->name ?? __('No company') }}@if($t->job) &middot; {{ $t->job->title }}@endif</span>
                        <span class="muted">{{ $t->last_message_at?->diffForHumans() ?? __('no messages yet') }}</span>
                    </button>
                @endforeach
            </aside>

            <section class="msg-thread" data-testid="thread">
                @if($open)
                    <h2>{{ $open->otherParty(auth()->user())?->displayName() ?? __('Conversation') }}</h2>
                    <p class="muted">{{ $open->company?->name }}@if($open->job) &middot; {{ __('about') }} {{ $open->job->title }}@endif</p>
                    @unless($blocked)
                        <button type="button" class="link" wire:click="blockCounterparty" wire:confirm="{{ __('Block this person? Neither of you will be able to message the other.') }}" data-testid="block-from-thread">{{ __('Block this person') }}</button>
                    @endunless
                    <div data-testid="message-list">
                        @forelse($messages as $m)
                            <article @class(['msg-bubble', 'mine' => (int) $m->sender_id === (int) auth()->id()]) wire:key="msg-{{ $m->id }}" data-testid="message-{{ $m->id }}" @if($loop->last) x-data x-init="$el.scrollIntoView({block: 'nearest'})" @endif>
                                <p>{!! nl2br(e($m->body)) !!}</p>
                                <p class="muted">{{ $m->sender?->displayName() }} &middot; {{ \App\Support\Dates::format($m->created_at) }}@if($m->read_at) &middot; {{ __('read') }}@endif</p>
                                @if((int) $m->sender_id !== (int) auth()->id())
                                    <details class="sf-report" @if($errors->has('report.message-'.$m->id)) open @endif>
                                        <summary class="link">{{ __('Report') }}</summary>
                                        <div class="sf-report-box">
                                            <input type="text" maxlength="500" wire:model="reportReason.message-{{ $m->id }}" aria-label="{{ __('Why are you reporting this message') }}" data-testid="report-reason-message-{{ $m->id }}" placeholder="{{ __('Why are you reporting this?') }}">
                                            <button type="button" class="btn secondary" wire:click="reportMessage({{ $m->id }})" data-testid="report-message-{{ $m->id }}">{{ __('Send report') }}</button>
                                            @error('report.message-'.$m->id)<p class="err">{{ $message }}</p>@enderror
                                        </div>
                                    </details>
                                @endif
                            </article>
                        @empty
                            <p class="muted" data-testid="thread-empty">{{ __('No messages in this conversation yet.') }}</p>
                        @endforelse
                    </div>
                    @if($blocked)
                        <p class="muted" data-testid="thread-blocked">{{ __('Messaging is unavailable with this person.') }}</p>
                        @if($iBlocked)
                            <button type="button" class="btn secondary" wire:click="unblockCounterparty" data-testid="unblock-from-thread">{{ __('Unblock') }}</button>
                        @endif
                    @else
                        <form wire:submit="send">
                            <textarea wire:model="body" rows="3" maxlength="4000" data-testid="msg-input" aria-label="{{ __('Message') }}" placeholder="{{ __('Write a message') }}"></textarea>
                            @error('body')<p class="err">{{ $message }}</p>@enderror
                            <button type="submit" class="btn" data-testid="msg-send">{{ __('Send') }}</button>
                        </form>
                    @endif
                @endif
            </section>
        </div>
    @endif
</div>

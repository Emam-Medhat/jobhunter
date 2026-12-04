<div>
    <h1>{{ __('My applications') }}</h1>
    <p class="muted">{{ __('Your own tracker. Moving a card only records it here. For a company on this site, marking a job as applied shows you to them as a self-reported applicant, nothing more. No application is submitted for you.') }}</p>
    @if($message)<p role="status" class="notice" data-testid="app-message">{{ $message }}</p>@endif
    @if($due > 0)<p class="notice" data-testid="due-count">{{ trans_choice(':count follow-up|:count follow-ups', $due, ['count' => $due]) }} {{ __('due today or overdue.') }}</p>@endif
    <form wire:submit="add" class="filters">
        <label>{{ __('Job title') }} <input type="text" wire:model="title" maxlength="190" aria-label="{{ __('Job title') }}" required></label>
        <label>{{ __('Company') }} <input type="text" wire:model="company_name" maxlength="190" aria-label="{{ __('Company') }}" required></label>
        <label>{{ __('Link') }} <input type="url" wire:model="url" maxlength="500" aria-label="{{ __('Link') }}"></label>
        <label>{{ __('Stage') }} <select wire:model="stage" aria-label="{{ __('Stage') }}">@foreach(\App\Models\Application::STAGES as $k => $l)<option value="{{ $k }}">{{ __($l) }}</option>@endforeach</select></label>
        <button type="submit">{{ __('Add') }}</button>
        @error('title')<span class="error">{{ $message }}</span>@enderror @error('company_name')<span class="error">{{ $message }}</span>@enderror
    </form>
    <label class="inline"><input type="checkbox" wire:model.live="showArchived" aria-label="{{ __('Show archived') }}"> {{ __('Show archived') }}</label>
    <div class="kanban auto-grid-start" data-testid="kanban">
    @foreach(\App\Models\Application::STAGES as $k => $label)
        <section class="card" data-stage="{{ $k }}" wire:key="col-{{ $k }}"><h3>{{ $label }} <span class="badge">{{ count($columns[$k] ?? []) }}</span></h3>
        @foreach($columns[$k] ?? [] as $a)
            <article wire:key="app-{{ $a->id }}" data-app="{{ $a->id }}" class="card">
                <strong>{{ $a->title }}</strong><br><span class="muted">{{ $a->company_name }}</span>@if($a->marked_applied_at)<br><small class="chip" data-testid="self-reported-{{ $a->id }}">{{ __('Self-reported: you marked this as applied. Nothing was sent to the employer.') }}</small>@endif
                @if($a->next_action_at)<br><small class="{{ $a->next_action_at->lte(today()) ? 'error' : 'muted' }}">{{ $a->next_action ?: 'Follow up' }}: {{ $a->next_action_at->toFormattedDateString() }}</small> <button type="button" class="link" wire:click="snooze({{ $a->id }})" data-testid="snooze-{{ $a->id }}" title="{{ __('Snooze 1 week') }}">{{ __('+1w') }}</button>
                @elseif(in_array($a->stage, ['applied', 'screening', 'interview', 'offer'], true) && $a->updated_at->lte(now()->subDays(7)))<br><small class="muted" data-testid="stale-{{ $a->id }}">{{ __('No follow-up scheduled') }}</small>@endif
                <div>
                    <select wire:change="move({{ $a->id }}, $event.target.value)" aria-label="Move {{ $a->title }}">@foreach(\App\Models\Application::STAGES as $sk => $sl)<option value="{{ $sk }}" @selected($sk === $a->stage)>{{ __($sl) }}</option>@endforeach</select>
                    <button type="button" wire:click="open({{ $a->id }})">{{ __('Details') }}</button>
                    @if($a->job_id)<a href="{{ route('jobs.show', $a->job_id) }}">{{ __('Job') }}</a>@endif
                </div>
            </article>
        @endforeach
        </section>
    @endforeach
    </div>
    @if($open)
    <section class="card" data-testid="app-detail" wire:key="detail-{{ $open->id }}"><h2>{{ $open->title }} {{ __('at') }} {{ $open->company_name }}</h2>
        @if($open->url)<p><a href="{{ $open->url }}" target="_blank" rel="noopener noreferrer nofollow">{{ __('Open the posting') }}</a></p>@endif
        <label>{{ __('Next step') }} <input type="text" wire:model="next_action" maxlength="255" aria-label="{{ __('Next step') }}"></label>
        <label>{{ __('Due date') }} <input type="date" wire:model="next_action_at" aria-label="{{ __('Due date') }}"></label>
        <label>{{ __('Notes') }} <textarea wire:model="notes" rows="4" maxlength="5000" aria-label="{{ __('Notes') }}"></textarea></label>
        <label>{{ __('CV version sent with this application') }}
            <select wire:model="cvId" data-testid="app-cv" aria-label="{{ __('CV version') }}">
                <option value="">{{ __('No CV chosen') }}</option>
                @foreach($cvs as $cv)
                    <option value="{{ $cv->id }}">{{ $cv->label ?: __('CV v:version', ['version' => $cv->version]) }}</option>
                @endforeach
            </select>
        </label>
        <p class="muted" data-testid="app-honesty">{{ __('This tracker records what you did. It never submits an application to an employer for you.') }}</p>
        <button type="button" wire:click="suggestFollowUp" data-testid="suggest-follow-up">{{ __('Suggest') }}</button>
        <button type="button" wire:click="saveDetails" data-testid="save-details">{{ __('Save') }}</button>
        <button type="button" wire:click="archive({{ $open->id }}, {{ $open->archived_at ? 'false' : 'true' }})">{{ $open->archived_at ? 'Restore' : 'Archive' }}</button>
        <h3>{{ __('Interviews') }}</h3>
        <div data-testid="app-interviews">
            @forelse($open->interviews as $i)
                <p wire:key="iv-{{ $i->id }}" data-testid="interview-{{ $i->id }}">
                    <strong>{{ \App\Support\Dates::format($i->scheduled_at) }}</strong>
                    &middot; {{ \App\Support\Labels::label('interview_kind', $i->kind) }}
                    @if($i->where) &middot; {{ $i->where }}@endif
                    @if($i->interviewer) &middot; {{ $i->interviewer }}@endif
                    &middot; <span class="muted">{{ \App\Support\Labels::label('interview_outcome', $i->outcome) }}</span>
                    <button type="button" class="link" wire:click="deleteInterview({{ $i->id }})" data-testid="interview-delete-{{ $i->id }}">{{ __('Remove') }}</button>
                    @if($i->notes)<br><span class="muted">{{ $i->notes }}</span>@endif
                </p>
            @empty
                <p class="muted" data-testid="interviews-empty">{{ __('No interviews recorded yet.') }}</p>
            @endforelse
        </div>
        <div class="grid">
            <label>{{ __('When') }} <input type="datetime-local" wire:model="interview_at" data-testid="interview-at"></label>
            <label>{{ __('Type') }}
                <select wire:model="interview_kind" data-testid="interview-kind">
                    @foreach(\App\Models\ApplicationInterview::KINDS as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach
                </select>
            </label>
            <label>{{ __('Where or link') }} <input type="text" wire:model="interview_where" maxlength="255" data-testid="interview-where"></label>
            <label>{{ __('Interviewer') }} <input type="text" wire:model="interview_interviewer" maxlength="190" data-testid="interview-interviewer"></label>
        </div>
        <label>{{ __('Interview notes') }} <textarea wire:model="interview_notes" rows="2" maxlength="2000" data-testid="interview-notes"></textarea></label>
        @error('interview')<p class="err" data-testid="interview-error">{{ $message }}</p>@enderror
        <button type="button" wire:click="addInterview" data-testid="interview-add">{{ __('Record interview') }}</button>

        <h3>{{ __('History') }}</h3>
        @foreach($open->events as $e)<p class="muted">{{ \App\Support\Dates::format($e->created_at) }}: {{ $e->type === 'stage_changed' ? __('moved from :from to :to', ['from' => \App\Support\Labels::stage($e->from_stage), 'to' => \App\Support\Labels::stage($e->to_stage)]) : \App\Support\Labels::label('application_event', $e->type) }}@if($e->note) ({{ $e->note }})@endif</p>@endforeach
    </section>
    @endif
</div>

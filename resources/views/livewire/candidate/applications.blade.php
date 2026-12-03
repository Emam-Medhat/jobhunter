<div>
    <h1>My applications</h1>
    <p class="muted">Your own tracker. Moving a card only records it here: nothing is sent to employers and no application is submitted for you.</p>
    @if($message)<p role="status" class="notice" data-testid="app-message">{{ $message }}</p>@endif
    @if($due > 0)<p class="notice" data-testid="due-count">{{ $due }} {{ \Illuminate\Support\Str::plural('follow-up', $due) }} due today or overdue.</p>@endif
    <form wire:submit="add" class="filters">
        <label>Job title <input type="text" wire:model="title" maxlength="190" aria-label="Job title" required></label>
        <label>Company <input type="text" wire:model="company_name" maxlength="190" aria-label="Company" required></label>
        <label>Link <input type="url" wire:model="url" maxlength="500" aria-label="Link"></label>
        <label>Stage <select wire:model="stage" aria-label="Stage">@foreach(\App\Models\Application::STAGES as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select></label>
        <button type="submit">Add</button>
        @error('title')<span class="error">{{ $message }}</span>@enderror @error('company_name')<span class="error">{{ $message }}</span>@enderror
    </form>
    <label class="inline"><input type="checkbox" wire:model.live="showArchived" aria-label="Show archived"> Show archived</label>
    <div class="kanban" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px;align-items:start" data-testid="kanban">
    @foreach(\App\Models\Application::STAGES as $k => $label)
        <section class="card" data-stage="{{ $k }}" wire:key="col-{{ $k }}"><h3>{{ $label }} <span class="badge">{{ count($columns[$k] ?? []) }}</span></h3>
        @foreach($columns[$k] ?? [] as $a)
            <article wire:key="app-{{ $a->id }}" data-app="{{ $a->id }}" class="card">
                <strong>{{ $a->title }}</strong><br><span class="muted">{{ $a->company_name }}</span>
                @if($a->next_action_at)<br><small class="{{ $a->next_action_at->lte(today()) ? 'error' : 'muted' }}">{{ $a->next_action ?: 'Follow up' }}: {{ $a->next_action_at->toFormattedDateString() }}</small> <button type="button" class="link" wire:click="snooze({{ $a->id }})" data-testid="snooze-{{ $a->id }}" title="{{ __('Snooze 1 week') }}">+1w</button>
                @elseif(in_array($a->stage, ['applied', 'screening', 'interview', 'offer'], true) && $a->updated_at->lte(now()->subDays(7)))<br><small class="muted" data-testid="stale-{{ $a->id }}">{{ __('No follow-up scheduled') }}</small>@endif
                <div>
                    <select wire:change="move({{ $a->id }}, $event.target.value)" aria-label="Move {{ $a->title }}">@foreach(\App\Models\Application::STAGES as $sk => $sl)<option value="{{ $sk }}" @selected($sk === $a->stage)>{{ $sl }}</option>@endforeach</select>
                    <button type="button" wire:click="open({{ $a->id }})">Details</button>
                    @if($a->job_id)<a href="{{ route('jobs.show', $a->job_id) }}">Job</a>@endif
                </div>
            </article>
        @endforeach
        </section>
    @endforeach
    </div>
    @if($open)
    <section class="card" data-testid="app-detail" wire:key="detail-{{ $open->id }}"><h2>{{ $open->title }} at {{ $open->company_name }}</h2>
        @if($open->url)<p><a href="{{ $open->url }}" target="_blank" rel="noopener noreferrer nofollow">Open the posting</a></p>@endif
        <label>Next step <input type="text" wire:model="next_action" maxlength="255" aria-label="Next step"></label>
        <label>Due date <input type="date" wire:model="next_action_at" aria-label="Due date"></label>
        <label>Notes <textarea wire:model="notes" rows="4" maxlength="5000" aria-label="Notes"></textarea></label>
        <button type="button" wire:click="suggestFollowUp" data-testid="suggest-follow-up">{{ __('Suggest') }}</button>
        <button type="button" wire:click="saveDetails" data-testid="save-details">Save</button>
        <button type="button" wire:click="archive({{ $open->id }}, {{ $open->archived_at ? 'false' : 'true' }})">{{ $open->archived_at ? 'Restore' : 'Archive' }}</button>
        <h3>History</h3>
        @foreach($open->events as $e)<p class="muted">{{ $e->created_at->toDayDateTimeString() }}: {{ $e->type === 'stage_changed' ? 'moved from '.$e->from_stage.' to '.$e->to_stage : $e->type }}@if($e->note) ({{ $e->note }})@endif</p>@endforeach
    </section>
    @endif
</div>

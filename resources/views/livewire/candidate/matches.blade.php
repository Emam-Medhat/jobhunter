<div @if($status === 'computing' || in_array($ai?->status, ['queued', 'running'], true)) wire:poll.4s @endif>
    <h1>Recommended jobs</h1>
    <p class="muted">Scores compare your default CV and profile with active jobs. They are estimates from text, not guarantees. Criteria without data on either side are left out of the score.</p>
    @if($status === 'needs_cv')
        <p class="notice" data-testid="matches-needs-cv">Upload a CV and set it as default, or add skills to your profile, to see matches. <a href="{{ route('cvs') }}">My CVs</a></p>
    @else
        @if($status === 'computing')<p data-testid="matches-computing">Calculating your matches...</p>@endif
        <form class="filters" wire:submit.prevent>
            <label>Minimum score <input type="number" min="0" max="100" wire:model.live.debounce.400ms="min" aria-label="Minimum score"></label>
            <label class="inline"><input type="checkbox" wire:model.live="gulf_only" aria-label="Gulf &amp; Egypt Only"> Gulf &amp; Egypt Only</label>
        </form>
        @if($canRerank)
        <section class="card" data-testid="ai-rerank"><h3>AI reranking of your top {{ \App\Services\Ai\AiTasks::RERANK_MAX }}</h3>
            <p class="muted">An AI reorders your best matches and gives a reason for each. It never changes the match score above. It is advice, not a fact.</p>
            @if($aiMessage)<p role="status" class="notice">{{ $aiMessage }}</p>@endif
            @if(! $ai || in_array($ai->status, ['failed', 'not_configured'], true))
                <button type="button" wire:click="rerank" data-testid="run-rerank" @disabled(! $aiConfigured)>Rerank with AI</button>@if(! $aiConfigured)<span class="muted"> AI is not set up on this server yet.</span>@endif
            @elseif($ai->status !== 'ok')<p>Working on it...</p>
            @else
                <p class="muted">By {{ $ai->provider }} ({{ $ai->model }})</p>
                <ol>@foreach($ai->result['order'] as $o)@if(isset($aiJobs[$o['job_id']]))<li><a href="{{ route('jobs.show', $o['job_id']) }}">{{ $aiJobs[$o['job_id']]->title }}</a>, {{ $aiJobs[$o['job_id']]->company_name }}<br><span class="muted">{{ $o['reason'] }}</span></li>@endif @endforeach</ol>
            @endif
        </section>
        @endif
        <p data-testid="match-count">{{ $rows->total() }} {{ \Illuminate\Support\Str::plural('match', $rows->total()) }}</p>
        <div class="job-grid">
        @foreach($rows as $m)
            <article data-match="{{ $m->job_id }}">
                <div class="match-head"><h3><a href="{{ route('jobs.show', $m->job_id) }}">{{ $m->job->title }}</a></h3> <span class="badge" data-testid="score">{{ $m->score }}%</span></div>
                <div class="muted">{{ $m->job->company_name }} &middot; {{ $m->job->location }}</div>
                <p>{{ $m->explanation }}</p>
                @if($m->matching_skills)<p><strong>Matching skills:</strong> {{ implode(', ', $m->matching_skills) }}</p>@endif
                @if($m->missing_skills)<p><strong>Missing skills:</strong> {{ implode(', ', $m->missing_skills) }}</p>@endif
                @if($m->strengths)<p><strong>Strengths:</strong></p><ul>@foreach($m->strengths as $x)<li>{{ $x }}</li>@endforeach</ul>@endif
                @if($m->weaknesses)<p><strong>Weaknesses:</strong></p><ul>@foreach($m->weaknesses as $x)<li>{{ $x }}</li>@endforeach</ul>@endif
            </article>
        @endforeach
        </div>
        {{ $rows->links() }}
    @endif
</div>

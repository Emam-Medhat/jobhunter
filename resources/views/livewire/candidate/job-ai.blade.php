<div @if($pending) wire:poll.3s @endif>
    <p><a href="{{ route('jobs.show', $job) }}">{{ __('&larr; Back to the job') }}</a></p>
    <h1>{{ __('AI career tools') }}</h1>
    <p class="muted">{{ __('For') }} <strong>{{ $job->title }}</strong> {{ __('at') }} {{ $job->company_name }}{{ __('. Everything here is advice drafted from your CV and the job text. Check it before you use it. Nothing is sent to anyone and no application is submitted for you.') }}</p>
    @if(! $cv)<p class="notice" data-testid="ai-needs-cv">{{ __('Upload a CV to use these tools.') }} <a href="{{ route('cvs') }}">{{ __('My CVs') }}</a></p>
    @else
    <p class="muted">{{ __('Using your CV:') }} {{ $cv->original_name ?? ('CV #'.$cv->id) }}@if($credits !== null) {{ __('&middot; AI credits:') }} <strong data-testid="credits">{{ $credits }}</strong>@endif</p>
    @if($message)<p role="status" class="notice" data-testid="ai-message">{{ $message }}</p>@endif
    @if(! $configured)<p class="notice" data-testid="ai-not-configured">{{ __('AI is not set up on this server yet, so the AI sections cannot run. The free checks work now.') }}</p>@endif

    <section class="card" data-testid="ats-rules"><h2>{{ __('ATS readiness (free, rules-based):') }} {{ $ats['score'] }}/100</h2>
        <p class="muted">{{ __('Checks what applicant tracking systems commonly need. It does not simulate any specific ATS.') }}</p>
        <ul>@foreach($ats['checks'] as $c)<li>{{ $c['pass'] ? 'OK' : 'Fix' }}: {{ $c['label'] }}@if(! $c['pass']) <span class="muted">{{ $c['fix'] }}</span>@endif</li>@endforeach</ul></section>

    <section class="card" data-testid="gap-local"><h2>{{ __('Skills in this job (free)') }}</h2>
        <p class="muted">{{ __('Compares skills our list recognises in the job text with your CV. Skills outside our list are not counted.') }}</p>
        <p><strong>{{ __('Your CV shows:') }}</strong> {{ $gap['matched'] ? implode(', ', $gap['matched']) : 'none of them' }}</p>
        <p><strong>{{ __('Not shown on your CV:') }}</strong> {{ $gap['missing'] ? implode(', ', $gap['missing']) : 'nothing found' }}</p></section>

    @foreach(['ats_ai', 'skills_gap', 'interview_prep', 'application_assist'] as $f)
        @php($r = $results[$f] ?? null)
        <section class="card" data-testid="ai-{{ $f }}" wire:key="f-{{ $f }}"><h2>{{ __(\App\Services\Ai\Features\AiFeatures::LABELS[$f]) }}</h2>
            @if($f === 'application_assist')<label>Question from the application form (optional) <textarea wire:model="question" maxlength="500" rows="2" aria-label="Application question"></textarea></label>@endif
            @if(! $r || in_array($r->status, ['failed', 'not_configured'], true))
                @if(isset($failed[$f]) && ! $r)<p class="error">Last try failed: {{ $failed[$f]->error }} You were not charged.</p>@endif
                <button type="button" wire:click="run('{{ $f }}')" data-testid="run-{{ $f }}" @disabled(! $configured)>Run{{ \App\Services\Ai\AiCredits::enabled() ? ' ('.\App\Services\Ai\AiCredits::cost($f).' credits)' : '' }}</button>
            @elseif($r->status !== 'ok' && \App\Support\Waiting::stalled($r->updated_at ?? $r->created_at))<p class="notice" role="status" data-testid="stalled-{{ $f }}">{ __('This is taking longer than expected. The background worker may be busy or stopped. Nothing is lost.') } <button type="button" class="btn secondary" wire:click="$refresh">{ __('Refresh') }</button></p>
            @elseif($r->status !== 'ok')<p data-testid="running-{{ $f }}">{{ __('Working on it...') }}</p>
            @else
                <p class="muted">Made by {{ $r->provider }} ({{ $r->model }}) on {{ \App\Support\Dates::format($r->completed_at) }}. This is an AI estimate, not a fact.</p>
                @if($f === 'ats_ai')
                    <p><strong>Score {{ $r->result['score'] }}/100</strong></p>
                    <ul>@foreach($r->result['issues'] as $i)<li>[{{ $i['severity'] }}] {{ $i['text'] }}</li>@endforeach</ul>
                    @if($r->result['missing_keywords'])<p><strong>Missing keywords:</strong> {{ implode(', ', $r->result['missing_keywords']) }}</p>@endif
                    @if($r->result['suggestions'])<ul>@foreach($r->result['suggestions'] as $s)<li>{{ $s }}</li>@endforeach</ul>@endif
                @elseif($f === 'skills_gap')
                    <p>{{ $r->result['summary'] }}</p>
                    <ul>@foreach($r->result['gaps'] as $g)<li><strong>{{ $g['skill'] }}</strong> ({{ $g['importance'] }}): {{ $g['how_to_close'] }}</li>@endforeach</ul>
                @elseif($f === 'interview_prep')
                    <ol>@foreach($r->result['questions'] as $q)<li><strong>{{ $q['question'] }}</strong><br><span class="muted">Why: {{ $q['why_asked'] }}</span><br>Tip: {{ $q['tip'] }}</li>@endforeach</ol>
                    @if($r->result['talking_points'])<p><strong>Talking points</strong></p><ul>@foreach($r->result['talking_points'] as $t)<li>{{ $t }}</li>@endforeach</ul>@endif
                    @if($r->result['risks'])<p><strong>Be ready for</strong></p><ul>@foreach($r->result['risks'] as $t)<li>{{ $t }}</li>@endforeach</ul>@endif
                @else
                    <p class="notice">Read and edit this before you use it. We checked it adds no new numbers, but only you know what is true.</p>
                    <div style="white-space:pre-wrap" data-testid="cover-letter">{{ $r->result['cover_letter'] }}</div>
                    @if($r->result['answer'])<p><strong>Draft answer</strong></p><div style="white-space:pre-wrap">{{ $r->result['answer'] }}</div>@endif
                    @foreach($r->result['warnings'] as $w)<p class="muted">{{ $w }}</p>@endforeach
                @endif
            @endif
        </section>
    @endforeach
    @endif
</div>

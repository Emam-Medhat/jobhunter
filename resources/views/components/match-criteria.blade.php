@props(['match'])
@php $comps = collect($match->components ?? [])->filter(fn ($c) => is_array($c) && isset($c['note'])); @endphp
@if($comps->isNotEmpty())
<ul class="match-criteria" data-testid="match-criteria">
    @foreach(\App\Services\Matching\Weights::LABELS as $key => $label)
        @php $c = $comps->get($key); @endphp
        @if($c)
            <li data-criterion="{{ $key }}" data-status="{{ $c['status'] }}">
                <span class="badge crit-{{ $c['status'] }}">{{ \App\Services\Matching\MatchNotes::statusLabel($c['status']) }}</span>
                <strong>{{ __($label) }}</strong>@if($c['score'] !== null) <bdi dir="ltr">{{ $c['score'] }}%</bdi>@endif
                <span class="muted">{{ \App\Services\Matching\MatchNotes::render($c['note']) }}</span>
            </li>
        @endif
    @endforeach
</ul>
@if(($match->gate['applied'] ?? false))
<p class="notice small" data-testid="match-gate">{{ ($match->gate['relevance'] ?? null) === null ? __('Capped at :cap: neither the title nor the skills could be compared, so we cannot tell whether the role fits (it would have been :raw).', ['cap' => $match->gate['cap'], 'raw' => $match->gate['raw']]) : __('Capped at :cap: the title and skills do not fit (fit :rel/100), however well place, pay and remote match (it would have been :raw).', ['cap' => $match->gate['cap'], 'rel' => $match->gate['relevance'], 'raw' => $match->gate['raw']]) }}</p>
@endif
<p class="muted small">{{ __('Score :score/100 is the weighted average of the criteria that were computed. Criteria marked "Not computed" are left out, not counted against you.', ['score' => $match->score]) }}</p>
@endif

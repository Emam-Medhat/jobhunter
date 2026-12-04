<div>
    <p><a href="{{ route('cvs') }}">{{ __('&larr; My CVs') }}</a></p>
    <h1>{{ __('Review CV version') }} {{ $cv->version }}</h1>
    <p class="notice">{{ __('Everything below was read automatically from your file and may be wrong or incomplete. Nothing here is confirmed until you check it. Edit anything and save.') }}</p>
    @if($cv->extraction_status === 'failed')
        <p class="error" data-testid="cv-extraction-error">{{ $cv->extraction_error }}</p>
    @elseif($cv->extraction_status === 'pending')
        <p data-testid="cv-pending">{{ __('Processing...') }}</p>
    @endif
    @if($saved)<p class="ok" data-testid="cv-saved">{{ __('Corrections saved.') }}</p>@endif
    <form wire:submit="save" class="stack">
        <fieldset><legend>{{ __('Contact') }}</legend><div class="grid">
            <label>{{ __('Full name') }} <input type="text" wire:model="form.full_name" aria-label="{{ __('Full name') }}"></label>
            <label>{{ __('Email') }} <input type="text" wire:model="form.email" aria-label="{{ __('Email') }}"></label>
            <label>{{ __('Phone') }} <input type="text" wire:model="form.phone" aria-label="{{ __('Phone') }}"></label>
            <label>{{ __('Location') }} <input type="text" wire:model="form.location" aria-label="{{ __('Location') }}"></label>
        </div></fieldset>
        <label>{{ __('Professional summary') }} <textarea wire:model="form.summary" rows="4" aria-label="{{ __('Summary') }}"></textarea></label>
        <label>{{ __('Skills (comma separated)') }} <textarea wire:model="skillsText" rows="2" aria-label="{{ __('Skills') }}"></textarea></label>
        <fieldset><legend>{{ __('Work experience') }}</legend>
            @foreach($form['experience'] as $i => $e)
                <div class="row" data-row="experience-{{ $i }}">
                    <input type="text" wire:model="form.experience.{{ $i }}.title" placeholder="{{ __('Job title') }}" aria-label="Job title {{ $i }}">
                    <input type="text" wire:model="form.experience.{{ $i }}.company" placeholder="{{ __('Company') }}" aria-label="Company {{ $i }}">
                    <input type="text" wire:model="form.experience.{{ $i }}.start" placeholder="{{ __('Start') }}" aria-label="Start {{ $i }}">
                    <input type="text" wire:model="form.experience.{{ $i }}.end" placeholder="{{ __('End') }}" aria-label="End {{ $i }}">
                    <textarea wire:model="form.experience.{{ $i }}.description" rows="3" placeholder="{{ __('Description') }}" aria-label="Description {{ $i }}"></textarea>
                    <button type="button" wire:click="remove('experience', {{ $i }})">{{ __('Remove') }}</button>
                </div>
            @endforeach
            <button type="button" wire:click="add('experience')">{{ __('Add experience') }}</button>
        </fieldset>
        <fieldset><legend>{{ __('Education') }}</legend>
            @foreach($form['education'] as $i => $e)
                <div class="row">
                    <input type="text" wire:model="form.education.{{ $i }}.degree" placeholder="{{ __('Degree') }}" aria-label="Degree {{ $i }}">
                    <input type="text" wire:model="form.education.{{ $i }}.institution" placeholder="{{ __('Institution') }}" aria-label="Institution {{ $i }}">
                    <input type="text" wire:model="form.education.{{ $i }}.year" placeholder="{{ __('Year') }}" aria-label="Year {{ $i }}">
                    <button type="button" wire:click="remove('education', {{ $i }})">{{ __('Remove') }}</button>
                </div>
            @endforeach
            <button type="button" wire:click="add('education')">{{ __('Add education') }}</button>
        </fieldset>
        <label>{{ __('Certifications (one per line)') }} <textarea wire:model="certsText" rows="3" aria-label="{{ __('Certifications') }}"></textarea></label>
        <fieldset><legend>{{ __('Languages') }}</legend>
            @foreach($form['languages'] as $i => $e)
                <div class="row">
                    <input type="text" wire:model="form.languages.{{ $i }}.language" placeholder="{{ __('Language') }}" aria-label="Language {{ $i }}">
                    <input type="text" wire:model="form.languages.{{ $i }}.level" placeholder="{{ __('Level') }}" aria-label="Level {{ $i }}">
                    <button type="button" wire:click="remove('languages', {{ $i }})">{{ __('Remove') }}</button>
                </div>
            @endforeach
            <button type="button" wire:click="add('languages')">{{ __('Add language') }}</button>
        </fieldset>
        <fieldset><legend>{{ __('Projects') }}</legend>
            @foreach($form['projects'] as $i => $e)
                <div class="row">
                    <input type="text" wire:model="form.projects.{{ $i }}.name" placeholder="{{ __('Project') }}" aria-label="Project {{ $i }}">
                    <input type="text" wire:model="form.projects.{{ $i }}.description" placeholder="{{ __('Description') }}" aria-label="Project description {{ $i }}">
                    <button type="button" wire:click="remove('projects', {{ $i }})">{{ __('Remove') }}</button>
                </div>
            @endforeach
            <button type="button" wire:click="add('projects')">{{ __('Add project') }}</button>
        </fieldset>
        <button type="submit">{{ __('Save corrections') }}</button>
    </form>
    <p><a href="{{ route('cvs.optimize', $cv) }}" data-testid="tailor-link">{{ __('Improve or tailor this CV with AI') }}</a></p>
    <h2>{{ __('AI analysis') }}</h2>
    <p class="notice">{{ __('AI results are estimates made from your CV text. They are not confirmed facts. Review them yourself.') }}</p>
    @error('analysis')<p class="error" data-testid="analysis-error">{{ $message }}</p>@enderror
    <p><button type="button" wire:click="analyze" wire:loading.attr="disabled" data-testid="analyze">{{ __('Analyse this CV') }}</button></p>
    @foreach($analyses as $a)
        <article data-analysis="{{ $a->id }}" data-status="{{ $a->status }}" @if(in_array($a->status, ['queued','running']) && ! \App\Support\Waiting::stalled($a->updated_at ?? $a->created_at)) wire:poll.5s @endif>
            <strong>{{ __('Analysis #') }}{{ $a->id }}</strong> &middot; {{ $a->created_at->format('Y-m-d H:i') }} &middot; <span data-testid="analysis-status">{{ \App\Support\Labels::label('ai_status', $a->status) }}</span>
            @if(in_array($a->status, ['queued','running']) && \App\Support\Waiting::stalled($a->updated_at ?? $a->created_at))<p class="notice" role="status" data-testid="analysis-stalled">{ __('This is taking longer than expected. The background worker may be busy or stopped. Nothing is lost.') } <button type="button" class="btn secondary" wire:click="$refresh">{ __('Refresh') }</button></p>@endif
            @if($a->provider)<span class="muted"> &middot; {{ $a->provider }} {{ $a->model }}</span>@endif
            @if($a->status === 'ok' && $a->result)
                @php $r = $a->result; @endphp
                <dl class="facts">
                    <dt>{{ __('Professional level') }}</dt><dd>{{ $r['professional_level'] }}</dd>
                    <dt>{{ __('CV quality score') }}</dt><dd>{{ $r['quality_score'] }}/100</dd>
                    <dt>{{ __('ATS compatibility') }}</dt><dd>{{ $r['ats_score'] }}/100</dd>
                    <dt>{{ __('Technical skills') }}</dt><dd>{{ implode(', ', $r['technical_skills']) }}</dd>
                    <dt>{{ __('Soft skills') }}</dt><dd>{{ implode(', ', $r['soft_skills']) }}</dd>
                    <dt>{{ __('Experience') }}</dt><dd>{{ $r['experience_assessment'] }}</dd>
                </dl>
                @foreach(['ats_issues' => 'ATS issues', 'missing_information' => 'Missing information', 'recommendations' => 'Recommendations'] as $k => $label)
                    @if(!empty($r[$k]))<p><strong>{{ $label }}</strong></p><ul>@foreach($r[$k] as $x)<li>{{ $x }}</li>@endforeach</ul>@endif
                @endforeach
            @elseif($a->error)<p class="muted" data-testid="analysis-note">{{ $a->error }}</p>@endif
        </article>
    @endforeach
    <details><summary>{{ __('Original extracted text') }}</summary><pre style="white-space:pre-wrap">{{ $cv->extracted_text }}</pre></details>
    <p><button type="button" wire:click="reparse" wire:confirm="Read the file again? This discards your corrections for this CV.">{{ __('Re-read file') }}</button></p>
</div>

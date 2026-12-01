<div>
    <p><a href="{{ route('cvs') }}">&larr; My CVs</a></p>
    <h1>Review CV version {{ $cv->version }}</h1>
    <p class="notice">Everything below was read automatically from your file and may be wrong or incomplete. Nothing here is confirmed until you check it. Edit anything and save.</p>
    @if($cv->extraction_status === 'failed')
        <p class="error" data-testid="cv-extraction-error">{{ $cv->extraction_error }}</p>
    @elseif($cv->extraction_status === 'pending')
        <p data-testid="cv-pending">Processing...</p>
    @endif
    @if($saved)<p class="ok" data-testid="cv-saved">Corrections saved.</p>@endif
    <form wire:submit="save" class="stack">
        <fieldset><legend>Contact</legend><div class="grid">
            <label>Full name <input type="text" wire:model="form.full_name" aria-label="Full name"></label>
            <label>Email <input type="text" wire:model="form.email" aria-label="Email"></label>
            <label>Phone <input type="text" wire:model="form.phone" aria-label="Phone"></label>
            <label>Location <input type="text" wire:model="form.location" aria-label="Location"></label>
        </div></fieldset>
        <label>Professional summary <textarea wire:model="form.summary" rows="4" aria-label="Summary"></textarea></label>
        <label>Skills (comma separated) <textarea wire:model="skillsText" rows="2" aria-label="Skills"></textarea></label>
        <fieldset><legend>Work experience</legend>
            @foreach($form['experience'] as $i => $e)
                <div class="row" data-row="experience-{{ $i }}">
                    <input type="text" wire:model="form.experience.{{ $i }}.title" placeholder="Job title" aria-label="Job title {{ $i }}">
                    <input type="text" wire:model="form.experience.{{ $i }}.company" placeholder="Company" aria-label="Company {{ $i }}">
                    <input type="text" wire:model="form.experience.{{ $i }}.start" placeholder="Start" aria-label="Start {{ $i }}">
                    <input type="text" wire:model="form.experience.{{ $i }}.end" placeholder="End" aria-label="End {{ $i }}">
                    <textarea wire:model="form.experience.{{ $i }}.description" rows="3" placeholder="Description" aria-label="Description {{ $i }}"></textarea>
                    <button type="button" wire:click="remove('experience', {{ $i }})">Remove</button>
                </div>
            @endforeach
            <button type="button" wire:click="add('experience')">Add experience</button>
        </fieldset>
        <fieldset><legend>Education</legend>
            @foreach($form['education'] as $i => $e)
                <div class="row">
                    <input type="text" wire:model="form.education.{{ $i }}.degree" placeholder="Degree" aria-label="Degree {{ $i }}">
                    <input type="text" wire:model="form.education.{{ $i }}.institution" placeholder="Institution" aria-label="Institution {{ $i }}">
                    <input type="text" wire:model="form.education.{{ $i }}.year" placeholder="Year" aria-label="Year {{ $i }}">
                    <button type="button" wire:click="remove('education', {{ $i }})">Remove</button>
                </div>
            @endforeach
            <button type="button" wire:click="add('education')">Add education</button>
        </fieldset>
        <label>Certifications (one per line) <textarea wire:model="certsText" rows="3" aria-label="Certifications"></textarea></label>
        <fieldset><legend>Languages</legend>
            @foreach($form['languages'] as $i => $e)
                <div class="row">
                    <input type="text" wire:model="form.languages.{{ $i }}.language" placeholder="Language" aria-label="Language {{ $i }}">
                    <input type="text" wire:model="form.languages.{{ $i }}.level" placeholder="Level" aria-label="Level {{ $i }}">
                    <button type="button" wire:click="remove('languages', {{ $i }})">Remove</button>
                </div>
            @endforeach
            <button type="button" wire:click="add('languages')">Add language</button>
        </fieldset>
        <fieldset><legend>Projects</legend>
            @foreach($form['projects'] as $i => $e)
                <div class="row">
                    <input type="text" wire:model="form.projects.{{ $i }}.name" placeholder="Project" aria-label="Project {{ $i }}">
                    <input type="text" wire:model="form.projects.{{ $i }}.description" placeholder="Description" aria-label="Project description {{ $i }}">
                    <button type="button" wire:click="remove('projects', {{ $i }})">Remove</button>
                </div>
            @endforeach
            <button type="button" wire:click="add('projects')">Add project</button>
        </fieldset>
        <button type="submit">Save corrections</button>
    </form>
    <details><summary>Original extracted text</summary><pre style="white-space:pre-wrap">{{ $cv->extracted_text }}</pre></details>
    <p><button type="button" wire:click="reparse" wire:confirm="Read the file again? This discards your corrections for this CV.">Re-read file</button></p>
</div>

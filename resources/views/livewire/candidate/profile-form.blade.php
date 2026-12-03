<div>
    <h1>My professional profile</h1>
    @if($saved)<p class="ok">Profile saved.</p>@endif
    <form wire:submit="save" class="stack">
        <fieldset><legend>Personal</legend>
            <div class="grid">
                <label>Full name <input type="text" wire:model="form.full_name"></label>
                <label>Email <input type="email" wire:model="form.email"></label>
                <label>Phone <input type="text" wire:model="form.phone"></label>
                <label>Nationality <input type="text" wire:model="form.nationality"></label>
                <label>Current country <input type="text" wire:model="form.current_country"></label>
                <label>Current city <input type="text" wire:model="form.current_city"></label>
            </div>
        </fieldset>
        <fieldset><legend>Professional</legend>
            <div class="grid">
                <label>Headline <input type="text" wire:model="form.headline"></label>
                <label>Current position <input type="text" wire:model="form.current_position"></label>
                <label>Years of experience <input type="number" min="0" wire:model="form.years_of_experience"></label>
                <label>English proficiency
                    <select wire:model="form.english_proficiency"><option value="">-</option>@foreach($englishLevels as $l)<option value="{{ $l }}">{{ ucfirst($l) }}</option>@endforeach</select></label>
                <label>Expected salary <input type="number" min="0" wire:model="form.expected_salary"></label>
                <label>Salary currency (ISO) <input type="text" maxlength="3" wire:model="form.salary_currency"></label>
                <label>Portfolio URL <input type="url" wire:model="form.portfolio_url"></label>
                <label>GitHub URL <input type="url" wire:model="form.github_url"></label>
                <label>LinkedIn URL <input type="url" wire:model="form.linkedin_url"></label>
            </div>
        </fieldset>
        <fieldset><legend>Preferences and eligibility</legend>
            <div class="grid">
                <label>Remote preference
                    <select wire:model="form.remote_preference"><option value="">-</option>@foreach($remoteOptions as $o)<option value="{{ $o }}">{{ ucfirst($o) }}</option>@endforeach</select></label>
                <label>Relocation
                    <select wire:model="form.relocation_preference"><option value="">-</option>@foreach($relocationOptions as $o)<option value="{{ $o }}">{{ ucfirst($o) }}</option>@endforeach</select></label>
                <label>Preferred countries (comma separated) <input type="text" wire:model="preferred_countries"></label>
                <label>Preferred job types (full_time, part_time, contract, internship, freelance) <input type="text" wire:model="preferred_employment_types"></label>
                <label>Preferred cities (comma separated) <input type="text" wire:model="preferred_cities"></label>
                <label>Work authorization (your own words) <input type="text" wire:model="form.work_authorization"></label>
                <label class="inline"><input type="checkbox" wire:model="form.requires_visa_sponsorship"> I need visa sponsorship</label>
            </div>
        </fieldset>
        <fieldset><legend>Technical skills</legend>
            <label>Skills (comma separated) <input type="text" wire:model="skills_text"></label>
        </fieldset>
        <fieldset><legend>Languages</legend>
            <div class="grid">
                @foreach($allLanguages as $lang)
                    <label>{{ $lang->name }}
                        <select wire:model="languages.{{ $lang->id }}"><option value="">-</option>@foreach($englishLevels as $l)<option value="{{ $l }}">{{ ucfirst($l) }}</option>@endforeach</select></label>
                @endforeach
            </div>
        </fieldset>
        <fieldset><legend>Professional experience</legend>
            @foreach($experiences as $i => $e)
                <div class="repeat" wire:key="exp-{{ $i }}">
                    <div class="grid">
                        <label>Title <input type="text" wire:model="experiences.{{ $i }}.title"></label>
                        <label>Company <input type="text" wire:model="experiences.{{ $i }}.company"></label>
                        <label>Location <input type="text" wire:model="experiences.{{ $i }}.location"></label>
                        <label>Start <input type="date" wire:model="experiences.{{ $i }}.start_date"></label>
                        <label>End <input type="date" wire:model="experiences.{{ $i }}.end_date"></label>
                        <label class="inline"><input type="checkbox" wire:model="experiences.{{ $i }}.is_current"> Current</label>
                    </div>
                    <label>Description <textarea wire:model="experiences.{{ $i }}.description" rows="3"></textarea></label>
                    @error("experiences.$i.*")<p class="err">{{ $message }}</p>@enderror
                    <button type="button" class="link" wire:click="removeExperience({{ $i }})">Remove</button>
                </div>
            @endforeach
            <button type="button" class="btn secondary" wire:click="addExperience">Add experience</button>
        </fieldset>
        <fieldset><legend>Education</legend>
            @foreach($educations as $i => $e)
                <div class="repeat" wire:key="edu-{{ $i }}"><div class="grid">
                    <label>Institution <input type="text" wire:model="educations.{{ $i }}.institution"></label>
                    <label>Degree <input type="text" wire:model="educations.{{ $i }}.degree"></label>
                    <label>Field <input type="text" wire:model="educations.{{ $i }}.field_of_study"></label>
                    <label>Start year <input type="number" wire:model="educations.{{ $i }}.start_year"></label>
                    <label>End year <input type="number" wire:model="educations.{{ $i }}.end_year"></label>
                </div>
                @error("educations.$i.*")<p class="err">{{ $message }}</p>@enderror
                <button type="button" class="link" wire:click="removeEducation({{ $i }})">Remove</button></div>
            @endforeach
            <button type="button" class="btn secondary" wire:click="addEducation">Add education</button>
        </fieldset>
        <fieldset><legend>Certifications</legend>
            @foreach($certifications as $i => $c)
                <div class="repeat" wire:key="cert-{{ $i }}"><div class="grid">
                    <label>Name <input type="text" wire:model="certifications.{{ $i }}.name"></label>
                    <label>Issuer <input type="text" wire:model="certifications.{{ $i }}.issuer"></label>
                    <label>Credential URL <input type="url" wire:model="certifications.{{ $i }}.credential_url"></label>
                </div>
                @error("certifications.$i.*")<p class="err">{{ $message }}</p>@enderror
                <button type="button" class="link" wire:click="removeCertification({{ $i }})">Remove</button></div>
            @endforeach
            <button type="button" class="btn secondary" wire:click="addCertification">Add certification</button>
        </fieldset>
        @if($errors->any())<p class="err">Please fix the highlighted fields:</p><ul class="err">@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul>@endif
        <button class="btn" type="submit">Save profile</button>
    </form>
</div>

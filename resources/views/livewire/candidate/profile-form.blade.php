<div class="pf">
    <header class="page-head">
        <div>
            <h1>My professional profile</h1>
            <p class="muted">{{ __('This is what match scores and eligibility checks are built from. The more of it you fill in, the less guessing.') }}</p>
        </div>
    </header>
    @if($saved)<p class="ok" data-testid="profile-saved">Profile saved.</p>@endif
    <div class="pf-layout">
    <aside class="pf-side" aria-label="{{ __('Profile summary') }}">
        <div class="pf-card pf-summary">
            @if($avatarUrl)<img class="pf-avatar" src="{{ $avatarUrl }}" alt="" style="object-fit:cover">@else<span class="pf-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(data_get($form, 'full_name') ?: auth()->user()->name, 0, 1)) }}</span>@endif
            <strong>{{ data_get($form, 'full_name') ?: auth()->user()->name }}</strong>
            <span class="muted">{{ data_get($form, 'headline') ?: __('No headline yet') }}</span>
            <div class="pf-completion" data-testid="profile-completion">
                <div class="bar"><span style="width: {{ $completion }}%"></span></div>
                <small class="muted">{{ $completion }}% {{ __('complete') }}</small>
            </div>
            <dl class="pf-facts">
                <div><dt>{{ __('Skills') }}</dt><dd>{{ count(array_filter(array_map('trim', explode(',', (string) $skills_text)))) }}</dd></div>
                <div><dt>{{ __('Experience') }}</dt><dd>{{ count($experiences) }}</dd></div>
                <div><dt>{{ __('Education') }}</dt><dd>{{ count($educations) }}</dd></div>
                <div><dt>{{ __('Certifications') }}</dt><dd>{{ count($certifications) }}</dd></div>
                <div><dt>{{ __('Publications') }}</dt><dd>{{ count($publications) }}</dd></div>
                <div><dt>{{ __('Awards') }}</dt><dd>{{ count($awards) }}</dd></div>
                <div><dt>{{ __('Volunteering') }}</dt><dd>{{ count($volunteer) }}</dd></div>
            </dl>
            <p class="muted pf-tip">{{ __('Your profile is used to score jobs and to fill in eligibility checks. It stays private unless you turn on the public profile further down.') }}</p>
        </div>
    </aside>
    <form wire:submit="save" class="stack pf-main">
        <fieldset class="pf-card"><legend>Personal</legend>
            <div class="grid">
                <label>Full name <input type="text" wire:model="form.full_name"></label>
                <label>Email <input type="email" wire:model="form.email"></label>
                <label>Phone <input type="text" wire:model="form.phone"></label>
                <label>Nationality <input type="text" wire:model="form.nationality"></label>
                <label>Current country <input type="text" wire:model="form.current_country"></label>
                <label>Current city <input type="text" wire:model="form.current_city"></label>
            </div>
        </fieldset>
        <fieldset class="pf-card"><legend>Professional</legend>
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
        <fieldset class="pf-card"><legend>Preferences and eligibility</legend>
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
        <fieldset class="pf-card"><legend>Technical skills</legend>
            <label>Skills (comma separated) <input type="text" wire:model="skills_text"></label>
            @if($endorsementCounts->isNotEmpty())
                <div class="muted" data-testid="endorsement-counts">
                    {{ __('Endorsements from other people:') }}
                    @foreach($endorsementCounts as $e)<span class="chip">{{ $e->name }} - {{ $e->total }}</span>@endforeach
                </div>
            @endif
        </fieldset>
        <fieldset class="pf-card"><legend>Languages</legend>
            <div class="grid">
                @foreach($allLanguages as $lang)
                    <label>{{ $lang->name }}
                        <select wire:model="languages.{{ $lang->id }}"><option value="">-</option>@foreach($englishLevels as $l)<option value="{{ $l }}">{{ ucfirst($l) }}</option>@endforeach</select></label>
                @endforeach
            </div>
        </fieldset>
        <fieldset class="pf-card"><legend>Professional experience</legend>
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
        <fieldset class="pf-card"><legend>Education</legend>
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
        <fieldset class="pf-card"><legend>Certifications</legend>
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
        <fieldset class="pf-card" id="public"><legend>Public profile</legend>
            <p class="muted" style="margin-top:0">{{ __('Off by default. When it is on, anyone with the link can read the sections you filled in. Your email, phone, salary and visa details are never shown.') }}</p>
            <label class="inline"><input type="checkbox" wire:model.live="public_profile" data-testid="public-toggle"> {{ __('Make my profile public') }}</label>
            @if($public_profile)
                <p class="ok" data-testid="public-on">{{ __('Your profile is public at the link below.') }}</p>
            @else
                <p class="muted" data-testid="public-off">{{ __('Your profile is private. No public link works right now.') }}</p>
            @endif
            <div class="grid">
                <label>Profile link
                    <span class="pf-slug"><span>/p/</span><input type="text" wire:model="slug" placeholder="your-name" data-testid="slug-input"></span>
                    <small class="muted">Lowercase letters, numbers and dashes. Left empty, one is made from your name.</small>
                </label>
                <label>About <textarea wire:model="about" rows="4" maxlength="3000"></textarea></label>
            </div>
            @if($publicUrl)
                <div class="pf-public-link"><span class="muted">{{ __('Public link') }}</span><code data-testid="public-url">{{ $publicUrl }}</code></div>
            @endif
            @error('slug')<p class="err">{{ $message }}</p>@enderror
            <div class="pf-media">
                <figure>
                    <figcaption>{{ __('Profile photo (JPEG, PNG or WebP, up to 2 MB)') }}</figcaption>
                    @if($avatar && $avatar->isPreviewable())<img src="{{ $avatar->temporaryUrl() }}" alt="{{ __('New photo preview') }}">
                    @elseif($avatar)<figcaption>{{ __('Selected file:') }} {{ $avatar->getClientOriginalName() }}</figcaption>
                    @elseif($avatarUrl)<img src="{{ $avatarUrl }}" alt="{{ __('Current photo') }}" data-testid="avatar-current">@endif
                    <input type="file" wire:model="avatar" accept="image/jpeg,image/png,image/webp" data-testid="avatar-input">
                    <div wire:loading wire:target="avatar" class="muted">{{ __('Uploading...') }}</div>
                    @error('avatar')<p class="err">{{ $message }}</p>@enderror
                    @if($avatarUrl)<button type="button" class="link" wire:click="removeImage('avatar')">{{ __('Remove photo') }}</button>@endif
                </figure>
                <figure class="cover">
                    <figcaption>{{ __('Cover image (up to 4 MB)') }}</figcaption>
                    @if($cover && $cover->isPreviewable())<img src="{{ $cover->temporaryUrl() }}" alt="{{ __('New cover preview') }}">
                    @elseif($cover)<figcaption>{{ __('Selected file:') }} {{ $cover->getClientOriginalName() }}</figcaption>
                    @elseif($coverUrl)<img src="{{ $coverUrl }}" alt="{{ __('Current cover') }}" data-testid="cover-current">@endif
                    <input type="file" wire:model="cover" accept="image/jpeg,image/png,image/webp" data-testid="cover-input">
                    <div wire:loading wire:target="cover" class="muted">{{ __('Uploading...') }}</div>
                    @error('cover')<p class="err">{{ $message }}</p>@enderror
                    @if($coverUrl)<button type="button" class="link" wire:click="removeImage('cover')">{{ __('Remove cover') }}</button>@endif
                </figure>
            </div>
            <p class="muted">{{ __('Images are stored on this server for now. A managed media service is not set up yet.') }}</p>
        </fieldset>
        <fieldset class="pf-card"><legend>Projects</legend>
            @foreach($projects as $i => $pr)
                <div class="repeat" wire:key="proj-{{ $i }}"><div class="grid">
                    <label>Name <input type="text" wire:model="projects.{{ $i }}.name"></label>
                    <label>Link <input type="url" wire:model="projects.{{ $i }}.url" placeholder="https://"></label>
                </div>
                <label>Description <textarea wire:model="projects.{{ $i }}.description" rows="2"></textarea></label>
                @error("projects.$i.*")<p class="err">{{ $message }}</p>@enderror
                <button type="button" class="link" wire:click="removeProject({{ $i }})">Remove</button></div>
            @endforeach
            <button type="button" class="btn secondary" wire:click="addProject" data-testid="add-project">Add project</button>
        </fieldset>
        <fieldset class="pf-card"><legend>Publications</legend>
            @foreach($publications as $i => $pub)
                <div class="repeat" wire:key="pub-{{ $i }}"><div class="grid">
                    <label>Title <input type="text" wire:model="publications.{{ $i }}.title"></label>
                    <label>Publisher <input type="text" wire:model="publications.{{ $i }}.publisher"></label>
                    <label>Link <input type="url" wire:model="publications.{{ $i }}.url" placeholder="https://"></label>
                    <label>Date <input type="date" wire:model="publications.{{ $i }}.published_on"></label>
                </div>
                <label>Description <textarea wire:model="publications.{{ $i }}.description" rows="2"></textarea></label>
                @error("publications.$i.*")<p class="err">{{ $message }}</p>@enderror
                <button type="button" class="link" wire:click="removePublication({{ $i }})">Remove</button></div>
            @endforeach
            <button type="button" class="btn secondary" wire:click="addPublication" data-testid="add-publication">Add publication</button>
        </fieldset>
        <fieldset class="pf-card"><legend>Awards</legend>
            @foreach($awards as $i => $aw)
                <div class="repeat" wire:key="award-{{ $i }}"><div class="grid">
                    <label>Title <input type="text" wire:model="awards.{{ $i }}.title"></label>
                    <label>Issuer <input type="text" wire:model="awards.{{ $i }}.issuer"></label>
                    <label>Date <input type="date" wire:model="awards.{{ $i }}.awarded_on"></label>
                </div>
                <label>Description <textarea wire:model="awards.{{ $i }}.description" rows="2"></textarea></label>
                @error("awards.$i.*")<p class="err">{{ $message }}</p>@enderror
                <button type="button" class="link" wire:click="removeAward({{ $i }})">Remove</button></div>
            @endforeach
            <button type="button" class="btn secondary" wire:click="addAward" data-testid="add-award">Add award</button>
        </fieldset>
        <fieldset class="pf-card"><legend>Volunteer experience</legend>
            @foreach($volunteer as $i => $v)
                <div class="repeat" wire:key="vol-{{ $i }}"><div class="grid">
                    <label>Organisation <input type="text" wire:model="volunteer.{{ $i }}.organisation"></label>
                    <label>Role <input type="text" wire:model="volunteer.{{ $i }}.role"></label>
                    <label>Started <input type="date" wire:model="volunteer.{{ $i }}.started_on"></label>
                    <label>Ended <input type="date" wire:model="volunteer.{{ $i }}.ended_on"></label>
                </div>
                <label>Description <textarea wire:model="volunteer.{{ $i }}.description" rows="2"></textarea></label>
                @error("volunteer.$i.*")<p class="err">{{ $message }}</p>@enderror
                <button type="button" class="link" wire:click="removeVolunteer({{ $i }})">Remove</button></div>
            @endforeach
            <button type="button" class="btn secondary" wire:click="addVolunteer" data-testid="add-volunteer">Add volunteer experience</button>
        </fieldset>
        <fieldset class="pf-card"><legend>Recommendations</legend>
            <p class="muted" style="margin-top:0">{{ __('Other people write these from your public profile. Nothing is shown until you accept it.') }}</p>
            @forelse($recommendations as $rec)
                <div class="repeat pf-rec" wire:key="rec-{{ $rec->id }}" data-testid="recommendation-row-{{ $rec->id }}">
                    <strong>{{ $rec->author?->name ?? __('Someone') }}</strong>
                    @if(filled($rec->relationship))<span class="muted">{{ $rec->relationship }}</span>@endif
                    <p>{{ \Illuminate\Support\Str::limit($rec->body, 240) }}</p>
                    <span class="muted" data-testid="recommendation-status-{{ $rec->id }}">
                        {{ $rec->status === 'accepted' ? __('Shown on your public profile') : ($rec->status === 'hidden' ? __('Hidden') : __('Waiting for your decision')) }}
                    </span>
                    <div>
                        @if($rec->status !== 'accepted')
                            <button type="button" class="btn secondary" wire:click="acceptRecommendation({{ $rec->id }})" data-testid="accept-{{ $rec->id }}">{{ __('Show it') }}</button>
                        @endif
                        @if($rec->status !== 'hidden')
                            <button type="button" class="link" wire:click="hideRecommendation({{ $rec->id }})" data-testid="hide-{{ $rec->id }}">{{ __('Hide it') }}</button>
                        @endif
                    </div>
                </div>
            @empty
                <p class="muted" data-testid="no-recommendations">{{ __('No recommendations yet.') }}</p>
            @endforelse
        </fieldset>
        @if($errors->any())<p class="err">Please fix the highlighted fields:</p><ul class="err">@foreach($errors->all() as $m)<li>{{ $m }}</li>@endforeach</ul>@endif
        <div class="pf-actions">
            <button class="btn" type="submit">{{ __('Save profile') }}</button>
            <span class="muted">{{ __('Saved changes apply to your next match run.') }}</span>
        </div>
    </form>
    </div>
</div>

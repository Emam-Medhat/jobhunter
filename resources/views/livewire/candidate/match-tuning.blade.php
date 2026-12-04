<div>
    <h1>{{ __('Tune your matching') }}</h1>
    <p class="muted">{{ __('These are the only things the matcher uses besides your default CV. Change them, save, and your recommended jobs are re-scored.') }}</p>
    <form wire:submit="save" class="card" data-testid="tune-form">
        <div class="tune-grid">
            <label>{{ __('Target job titles (comma separated)') }}
                <input type="text" wire:model="target_titles" data-testid="tune-titles" placeholder="{{ __('e.g. Backend Developer, Software Engineer') }}">
                @error('target_titles')<span class="err">{{ $message }}</span>@enderror
            </label>
            <label>{{ __('Skills (comma separated)') }}
                <input type="text" wire:model="skills_text" data-testid="tune-skills">
                @error('skills_text')<span class="err">{{ $message }}</span>@enderror
            </label>
            <label>{{ __('Target seniority') }}
                <select wire:model="target_seniority" data-testid="tune-seniority"><option value="">{{ __('Not set') }}</option>@foreach($levels as $i => $name)<option value="{{ $i }}">{{ __($name) }}</option>@endforeach</select>
            </label>
            <label>{{ __('Countries you want to work in (comma separated)') }}
                <input type="text" wire:model="preferred_countries" data-testid="tune-countries">
            </label>
            <label>{{ __('Cities you want to work in (comma separated)') }}
                <input type="text" wire:model="preferred_cities" data-testid="tune-cities">
            </label>
            <label>{{ __('Workplace preference') }}
                <select wire:model="remote_preference" data-testid="tune-remote"><option value="">{{ __('Not set') }}</option>@foreach($remoteOptions as $o)<option value="{{ $o }}">{{ \App\Support\Labels::label('remote_pref', $o) }}</option>@endforeach</select>
            </label>
            <label>{{ __('Salary floor') }}
                <input type="number" min="0" wire:model="expected_salary" data-testid="tune-salary">
                @error('expected_salary')<span class="err">{{ $message }}</span>@enderror
            </label>
            <label>{{ __('Salary currency (3 letters, e.g. USD)') }}
                <input type="text" maxlength="3" wire:model="salary_currency" data-testid="tune-currency">
                @error('salary_currency')<span class="err">{{ $message }}</span>@enderror
            </label>
            <label>{{ __('Salary floor is per') }}
                <select wire:model="salary_floor_period" data-testid="tune-period"><option value="">{{ __('Not set') }}</option><option value="hour">{{ __('hour') }}</option><option value="month">{{ __('month') }}</option><option value="year">{{ __('year') }}</option></select>
            </label>
        </div>
        <p class="muted small">{{ __('The salary floor is only compared when you give an amount, a currency and a period, and the job states its own period. Otherwise the card says "Not computed".') }}</p>
        <button type="submit" data-testid="tune-save">{{ __('Save and re-score') }}</button>
    </form>

    @if($saved)
        <p class="notice" role="status" data-testid="tune-saved">
            @if($state === 'needs_cv'){{ __('Saved. Add at least a skill, a target title or a CV so jobs can be scored.') }}
            @elseif($state === 'queued'){{ __('Saved. There are many jobs, so scoring runs in the background; the numbers below update when it finishes.') }}
            @else{{ __('Saved and re-scored.') }}@endif
        </p>
    @endif

    <section class="card" data-testid="tune-bands">
        <h2>{{ __('Your matches right now') }}</h2>
        <p data-testid="band-total">{{ trans_choice(':count scored job|:count scored jobs', $bands['total'], ['count' => $bands['total']]) }}</p>
        <ul>
            <li data-testid="band-high">{{ __('70 and above') }}: <bdi dir="ltr">{{ $bands['high'] }}</bdi></li>
            <li data-testid="band-mid">{{ __('50 to 69') }}: <bdi dir="ltr">{{ $bands['mid'] }}</bdi></li>
            <li data-testid="band-low">{{ __('30 to 49') }}: <bdi dir="ltr">{{ $bands['low'] }}</bdi></li>
            <li data-testid="band-below">{{ __('Below 30') }}: <bdi dir="ltr">{{ $bands['total'] - $bands['high'] - $bands['mid'] - $bands['low'] }}</bdi></li>
        </ul>
        <a class="btn" href="{{ route('matches') }}">{{ __('See recommended jobs') }}</a>
    </section>
</div>

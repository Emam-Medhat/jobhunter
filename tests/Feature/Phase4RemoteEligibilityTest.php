<?php

use App\Services\Jobs\RemoteEligibility as R;

it('reads an explicit eligible-country restriction as explicit', function () {
    expect(R::classify('Remote - UAE', 'Join our team.'))->toBe('country_mentioned')
        ->and(R::classify('Remote, KSA; Remote, UAE', ''))->toBe('country_mentioned')
        ->and(R::classify('Remote', 'This role is remote within Egypt only.'))->toBe('explicit_allowed')
        ->and(R::classify('Dubai', 'You must be based in the UAE to apply.'))->toBe('explicit_allowed');
});

it('reads an explicit contradictory restriction as contradicted even when a Gulf place is mentioned', function () {
    expect(R::classify('Remote, Oman', 'Candidates must reside in the UK. Our regional hub is in Dubai.'))->toBe('contradicted')
        ->and(R::classify('Remote - UAE', 'This is a US only role.'))->toBe('contradicted')
        ->and(R::classify('Muscat, Oman', 'This position is only open to candidates based in Europe.'))->toBe('contradicted');
});

it('treats a bare location mention as ambiguous (location_only), not as verified eligibility', function () {
    expect(R::classify('Cairo', 'Join a fast-growing team in a hybrid culture.'))->toBe('location_only')
        ->and(R::classify('Egypt', ''))->toBe('location_only')
        ->and(R::classify('Riyadh', 'Our regional office is in Dubai.'))->toBe('location_only');
});

it('flags an in-scope office plus remote locations for other regions as mixed, and out-of-scope as not_in_scope', function () {
    expect(R::classify('Abu Dhabi, UAE; APAC - Remote; Europe - Remote', ''))->toBe('mixed')
        ->and(R::classify('London, UK; Remote', 'Great role'))->toBe('not_in_scope');
});

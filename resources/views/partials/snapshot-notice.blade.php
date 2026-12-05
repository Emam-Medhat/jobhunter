{{-- This deployment is a fixed import, not a live feed: no scheduler runs here, so nothing is refreshed and nothing is marked expired. Shown wherever the counts or the list could be read as current. --}}
@php
    // The day this deployment's data was imported. Change it here when the data is imported again.
    // It sits in the view rather than in config so a cached config on the host cannot hide the notice.
    $snapshotAt = \Illuminate\Support\Carbon::parse('2026-12-05');
    // Full month name in both languages; the Arabic names come from Dates, the English from Carbon.
    $snapshotDate = app()->getLocale() === 'ar' ? \App\Support\Dates::format($snapshotAt, false) : $snapshotAt->format('j F Y');
@endphp
<p class="notice snapshot-notice" role="note" data-testid="snapshot-notice">{{ __('Fixed snapshot: this deployment was imported on :date. Listings are not refreshed automatically here, so availability and expiry may be out of date. Check the original posting before you apply.', ['date' => $snapshotDate]) }}</p>

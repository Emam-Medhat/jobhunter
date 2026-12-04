<?php

use App\Livewire\Auth\Register;
use App\Livewire\Candidate\UxPrefs;
use App\Models\User;
use App\Support\Dates;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(fn () => app(\Database\Seeders\RolesAndPermissionsSeeder::class)->run());

it('renders stored UTC times in the signed-in user\'s zone and falls back to the app zone', function () {
    $at = Carbon::parse('2026-12-03 18:20:00', 'UTC');
    $u = User::factory()->create(['timezone' => null]);
    $this->actingAs($u);
    expect(Dates::format($at))->toBe('3 Dec 2026, 6:20 PM');           // no zone chosen: the app zone (UTC)
    $u->forceFill(['timezone' => 'Africa/Cairo'])->save();
    $this->actingAs($u->fresh());
    expect(Dates::format($at))->toBe('3 Dec 2026, 8:20 PM');           // Cairo is UTC+2 in December
    $u->forceFill(['timezone' => 'Not/AZone'])->save();
    $this->actingAs($u->fresh());
    expect(Dates::format($at))->toBe('3 Dec 2026, 6:20 PM');           // a bad stored value is ignored, not trusted
});

it('stores the browser zone at registration only when it is a real zone', function () {
    Livewire::test(Register::class)->set('name', 'Tz One')->set('email', 'tz1@example.test')->set('password', 'Str0ngPassw0rd')->set('password_confirmation', 'Str0ngPassw0rd')->set('timezone', 'Africa/Cairo')->call('register');
    Livewire::test(Register::class)->set('name', 'Tz Two')->set('email', 'tz2@example.test')->set('password', 'Str0ngPassw0rd')->set('password_confirmation', 'Str0ngPassw0rd')->set('timezone', '<script>x</script>')->call('register');
    expect(User::where('email', 'tz1@example.test')->value('timezone'))->toBe('Africa/Cairo')
        ->and(User::where('email', 'tz2@example.test')->value('timezone'))->toBeNull();
});

it('lets a person choose a zone on the appearance page and refuses an unknown one', function () {
    $u = User::factory()->create();
    Livewire::actingAs($u)->test(UxPrefs::class)->set('timezone', 'Asia/Dubai')->call('save')->assertHasNoErrors();
    expect($u->fresh()->timezone)->toBe('Asia/Dubai');
    Livewire::actingAs($u)->test(UxPrefs::class)->set('timezone', 'Mars/Base')->call('save')->assertHasErrors('timezone');
    expect($u->fresh()->timezone)->toBe('Asia/Dubai');
});

it('follows a daylight-saving change: the same UTC clock time shifts by an hour across the boundary', function () {
    $u = User::factory()->create(['timezone' => 'Europe/London']);
    $this->actingAs($u);
    expect(Dates::format(Carbon::parse('2026-03-28 12:00:00', 'UTC')))->toBe('28 Mar 2026, 12:00 PM')   // GMT
        ->and(Dates::format(Carbon::parse('2026-03-29 12:00:00', 'UTC')))->toBe('29 Mar 2026, 1:00 PM'); // BST starts on 29 March 2026
});

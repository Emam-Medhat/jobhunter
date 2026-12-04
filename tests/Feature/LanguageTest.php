<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

function arUser(): User
{
    return makeUser('candidate', ['name' => 'Arabic Tester']);
}

it('renders the signed-in shell left to right in English by default', function () {
    $user = arUser();
    $this->actingAs($user)->get('/dashboard')->assertOk()
        ->assertSee('dir="ltr"', false)
        ->assertSee('Dashboard');
});

it('switches a user to Arabic and renders the shell right to left', function () {
    $user = arUser();

    $this->actingAs($user)->post(route('language.switch', 'ar'))->assertRedirect();
    expect($user->fresh()->locale)->toBe('ar');

    $page = $this->actingAs($user->fresh())->get('/dashboard')->assertOk();
    $page->assertSee('dir="rtl"', false)
        ->assertSee('lang="ar"', false)
        ->assertSee('لوحة التحكم')
        ->assertSee('الوظائف')
        ->assertDontSee('>Dashboard<', false);
});

it('refuses an unsupported locale and leaves the user on English', function () {
    $user = arUser();

    $this->actingAs($user)->post('/language/fr')->assertNotFound();
    expect($user->fresh()->locale)->toBe('en');
});

it('switches back to English from Arabic', function () {
    $user = makeUser('candidate', ['name' => 'Arabic Tester', 'locale' => 'ar']);

    $this->actingAs($user)->post(route('language.switch', 'en'))->assertRedirect();
    expect($user->fresh()->locale)->toBe('en');
    $this->actingAs($user->fresh())->get('/dashboard')->assertOk()
        ->assertSee('dir="ltr"', false)
        ->assertSee('Dashboard');
});

it('renders the main signed-in screens in Arabic with RTL', function (string $url, string $arabic) {
    $user = makeUser('candidate', ['name' => 'Arabic Tester', 'locale' => 'ar']);

    $this->actingAs($user)->get($url)->assertOk()
        ->assertSee('dir="rtl"', false)
        ->assertSee($arabic);
})->with([
    'dashboard' => ['/dashboard', 'أرقامك'],
    'jobs' => ['/jobs', 'ابحث عن وظائف'],
    'applications' => ['/applications', 'طلبات التقديم'],
    'messages' => ['/messages', 'لا محادثات بعد'],
    'feed' => ['/feed', 'اكتب منشوراً'],
    'profile' => ['/profile', 'حفظ الملف الشخصي'],
    'companies' => ['/companies', 'كل الشركات'],
    'connections' => ['/connections', 'روابطك'],
    'notifications' => ['/notifications', 'الإشعارات'],
]);

it('has an Arabic string for every key in the language file', function () {
    $ar = json_decode(file_get_contents(lang_path('ar.json')), true);
    app()->setLocale('ar');

    // Proper nouns, commands and units that stay identical in Arabic by design.
    $keptAsIs = ['(CC BY 4.0)', '(CC0)', '/p/', 'Ctrl + K', 'G', 'GLEIF', 'GLEIF:', 'Brønnøysund', '/100 · ATS', 'INSTALL.md', 'IP', 'Laravel', 'PHP', 'SEC EDGAR CIK', 'SIREN', 'Wikidata', 'Wikidata:', 'YTJ', 'https://', 'ms', 'php artisan db:seed --class=SourceSeeder', 'php artisan jobs:first-import', 'php artisan schedule:run'];

    $missing = [];
    foreach ($ar as $key => $value) {
        if (str_contains($key, '|')) {
            continue;   // plural forms are looked up through trans_choice, not __()
        }
        if (in_array($key, $keptAsIs, true) && $value === $key) {
            continue;
        }
        if ($value === '' || $value === $key) {
            $missing[] = $key;
        }
        if (__( $key) !== $value) {
            $missing[] = $key.' (lookup mismatch)';
        }
    }

    expect($missing)->toBe([]);
    expect(count($ar))->toBeGreaterThan(200);
});

it('keeps the appearance page able to save Arabic', function () {
    $user = arUser();

    Livewire::actingAs($user)->test('candidate.ux-prefs')
        ->set('locale', 'ar')->call('save')->assertHasNoErrors();

    expect($user->fresh()->locale)->toBe('ar');
});

it('localizes dates for the current locale', function () {
    $at = \Illuminate\Support\Carbon::parse('2026-12-04 18:20:00', 'Africa/Cairo');

    app()->setLocale('en');
    expect(\App\Support\Dates::format($at))->toBe('4 Dec 2026, 4:20 PM');

    app()->setLocale('ar');
    expect(\App\Support\Dates::format($at))->toBe('4 ديسمبر 2026، 4:20 م');
});

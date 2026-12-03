<?php

use Illuminate\Support\Facades\DB;

// Phase K: Global UX - Arabic RTL, dark mode, accessibility. Real MySQL (jobhunter_test).

it('runs against the isolated test database', function () {
    expect(DB::connection()->getDatabaseName())->toEndWith('_test');
});

it('has theme and locale columns with safe defaults', function () {
    foreach (['theme', 'locale'] as $col) { expect(Schema::hasColumn('users', $col))->toBeTrue(); }
    $u = makeUser('candidate');
    expect($u->fresh()->theme)->toBe('system')->and($u->fresh()->locale)->toBe('en');
});

it('saves appearance preferences and rejects invalid values', function () {
    $u = makeUser('candidate');
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\UxPrefs::class)
        ->set('theme', 'dark')->set('locale', 'ar')->call('save')
        ->assertSet('message', __('Preferences saved.'));
    expect($u->fresh()->theme)->toBe('dark')->and($u->fresh()->locale)->toBe('ar');
    Livewire\Livewire::actingAs($u)->test(\App\Livewire\Candidate\UxPrefs::class)
        ->set('theme', 'blue')->call('save')->assertHasErrors('theme');
});

it('renders RTL Arabic chrome for an Arabic user', function () {
    $u = makeUser('candidate', ['locale' => 'ar']);
    $html = $this->actingAs($u)->get('/dashboard')->assertOk()->getContent();
    expect($html)->toContain('dir="rtl"')->toContain('lang="ar"')
        ->toContain('الوظائف')   // "Jobs" nav label translated
        ->toContain('القائمة الرئيسية');
});

it('renders LTR English chrome by default', function () {
    $u = makeUser('candidate');
    $html = $this->actingAs($u)->get('/dashboard')->assertOk()->getContent();
    expect($html)->toContain('dir="ltr"')->toContain('lang="en"');
});

it('renders the chosen theme attribute on the document', function () {
    $dark = makeUser('candidate', ['theme' => 'dark']);
    expect($this->actingAs($dark)->get('/dashboard')->getContent())->toContain('data-theme="dark"');
    $light = makeUser('candidate', ['theme' => 'light']);
    expect($this->actingAs($light)->get('/dashboard')->getContent())->toContain('data-theme="light"');
});

it('ships a dark palette and system-follow rules in the stylesheet', function () {
    $css = file_get_contents(public_path('css/app.css'));
    expect($css)->toContain('[data-theme="dark"]')
        ->toContain('prefers-color-scheme: dark')
        ->toContain('[dir=rtl]')
        ->toContain('--control-bg');   // buttons/tabs/pagination follow the theme, never hardcoded white
});

it('has accessibility basics: skip link, aria-current, focus-visible, reduced-motion', function () {
    $u = makeUser('candidate');
    $html = $this->actingAs($u)->get('/jobs')->assertOk()->getContent();
    expect($html)->toContain('class="skip-link"')->toContain('id="main"')->toContain('aria-current="page"');
    $css = file_get_contents(public_path('css/app.css'));
    expect($css)->toContain(':focus-visible')->toContain('prefers-reduced-motion');
});

it('the Arabic translation file is valid and covers the nav labels', function () {
    $ar = json_decode(file_get_contents(base_path('lang/ar.json')), true);
    expect(json_last_error())->toBe(JSON_ERROR_NONE);
    foreach (['Dashboard', 'Jobs', 'Companies', 'Appearance', 'Main menu', 'Administration'] as $k) {
        expect($ar[$k] ?? null)->not->toBeNull();
    }
});

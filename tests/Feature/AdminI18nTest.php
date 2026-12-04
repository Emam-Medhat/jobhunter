<?php

use App\Livewire\Admin\Plans;
use Livewire\Livewire;

/** Counts inside sentences go through the plural selector (six Arabic forms), and plan names are translated on admin pages. */

it('writes counts in Arabic sentences with the right form', function () {
    app()->setLocale('ar');
    $k = ':name has reached its limit of :count run in 24 hours.|:name has reached its limit of :count runs in 24 hours.';
    expect(trans_choice($k, 1, ['name' => 'X', 'count' => 1]))->toContain('تشغيل واحد')
        ->and(trans_choice($k, 2, ['name' => 'X', 'count' => 2]))->toContain('تشغيلان')
        ->and(trans_choice($k, 4, ['name' => 'X', 'count' => 4]))->toContain('4 تشغيلات')
        ->and(trans_choice($k, 12, ['name' => 'X', 'count' => 12]))->toContain('12 تشغيلاً');
    $a = 'Posted with :count attachment.|Posted with :count attachments.';
    expect(trans_choice($a, 1, ['count' => 1]))->toBe('نُشر مع مرفق واحد.')->and(trans_choice($a, 3, ['count' => 3]))->toBe('نُشر مع 3 مرفقات.');
    app()->setLocale('en');
    expect(trans_choice($a, 1, ['count' => 1]))->toBe('Posted with 1 attachment.')->and(trans_choice($a, 2, ['count' => 2]))->toBe('Posted with 2 attachments.');
});

it('shows plan names, not codes, on the admin plans page in Arabic', function () {
    $owner = makeUser('super_admin'); $owner->forceFill(['locale' => 'ar'])->save();
    $html = $this->actingAs($owner)->get(route('admin.plans'))->assertOk()->getContent();
    expect($html)->toContain('مجانية');
});

it('has no sentence in the admin and notification code that puts :n or :days into __() without a plural', function () {
    $bad = [];
    foreach (['app', 'resources/views'] as $dir) {
        $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir)));
        foreach ($it as $f) {
            if (! preg_match('/\.php$/', $f) || str_ends_with((string) $f, 'MatchNotes.php')) { continue; }   // MatchNotes: ":min" there is a score divisor, not a counted noun
            foreach (file($f) as $n => $line) {
                if (preg_match('/__\([\'"][^\'"]*:(n|days|min)\b/', $line) && ! str_contains($line, 'trans_choice')) { $bad[] = str_replace(base_path().'/', '', $f).':'.($n + 1); }
            }
        }
    }
    expect($bad)->toBe([]);
});

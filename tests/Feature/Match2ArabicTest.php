<?php

use App\Services\Matching\MatchNotes;

it('every plural string used by a view or class has all six Arabic forms in ar.json', function () {
    $ar = json_decode(file_get_contents(base_path('lang/ar.json')), true);
    $keys = [];
    $files = array_merge(glob(base_path('resources/views/**/*.blade.php')) ?: [], glob(base_path('resources/views/*/*/*.blade.php')) ?: [], glob(base_path('resources/views/*/*/*/*.blade.php')) ?: [], glob(base_path('app/*/*.php')) ?: [], glob(base_path('app/*/*/*.php')) ?: []);
    foreach ($files as $f) {
        if (preg_match_all('/trans_choice\(\s*(\'(?:[^\'\\\\]|\\\\.)*\'|"(?:[^"\\\\]|\\\\.)*")/', file_get_contents($f), $m)) {
            foreach ($m[1] as $q) { $keys[stripcslashes(substr($q, 1, -1))] = $f; }
        }
    }
    expect(count($keys))->toBeGreaterThan(20);
    foreach ($keys as $k => $f) {
        expect($ar)->toHaveKey($k);
        expect(count(explode('|', $ar[$k])))->toBe(6, "$k has not six Arabic forms ($f)");
    }
});

it('renders the right Arabic form for 0, 1, 2, 3, 11, 100 and 500', function () {
    app()->setLocale('ar');
    $t = fn (int $n) => trans_choice(':count match|:count matches', $n, ['count' => $n]);
    expect([$t(0), $t(1), $t(2), $t(3), $t(11), $t(100), $t(500)])->toBe(['لا تطابقات', 'تطابق واحد', 'تطابقان', '3 تطابقات', '11 تطابقًا', '100 تطابق', '500 تطابق']);
    $j = fn (int $n) => trans_choice(':count scored job|:count scored jobs', $n, ['count' => $n]);
    expect([$j(0), $j(1), $j(2), $j(3), $j(11), $j(100), $j(500)])->toBe(['لا وظائف مقيَّمة', 'وظيفة واحدة مقيَّمة', 'وظيفتان مقيَّمتان', '3 وظائف مقيَّمة', '11 وظيفة مقيَّمة', '100 وظيفة مقيَّمة', '500 وظيفة مقيَّمة']);
    $c = fn (int $n) => trans_choice(':count company|:count companies', $n, ['count' => $n]);
    expect([$c(1), $c(2), $c(10), $c(21), $c(200)])->toBe(['شركة واحدة', 'شركتان', '10 شركات', '21 شركة', '200 شركة']);
    app()->setLocale('en');
    expect(trans_choice(':count match|:count matches', 1, ['count' => 1]))->toBe('1 match')->and(trans_choice(':count match|:count matches', 500, ['count' => 500]))->toBe('500 matches');
});

it('the salary note names currency and period in Arabic and isolates the number; English keeps the code', function () {
    $note = ['salary_reaches', ['max' => 183800, 'floor' => 36000, 'cur' => 'USD', 'per' => 'year', 'est' => 'estimated with a fixed rate table']];
    app()->setLocale('ar');
    $ar = MatchNotes::render($note);
    expect($ar)->toContain("\u{2066}183,800\u{2069} دولار/سنة")->toContain("\u{2066}36,000\u{2069} دولار/سنة")->not->toContain('USD')->not->toContain('year');
    $egp = MatchNotes::render(['salary_below', ['max' => 20000, 'floor' => 30000, 'cur' => 'EGP', 'per' => 'month', 'est' => 'same currency and period']]);
    expect($egp)->toContain('جنيه مصري/شهر');
    app()->setLocale('en');
    expect(MatchNotes::render($note))->toBe('The job pays up to 183,800 USD/year, which reaches your floor of 36,000 USD/year (estimated with a fixed rate table).');
});

it('the years-of-experience note uses the Arabic plural form of the real number', function () {
    app()->setLocale('ar');
    $n = fn ($req, $you) => MatchNotes::render(['experience_cmp', ['req' => $req, 'you' => $you]]);
    expect($n(1, 2))->toBe('الوظيفة تطلب نحو سنة واحدة؛ ولديك سنتان.')->and($n(3, 11))->toContain('3 سنوات')->toContain('11 سنة');
    app()->setLocale('en');
    expect($n(1, 4))->toBe('The job asks for about 1 year; you have 4 years.');
});

it('the sidebar plan chip is translated and the log-out button keeps an accessible label', function () {
    $u = makeUser(); $u->forceFill(['locale' => 'ar'])->save();
    $html = $this->actingAs($u->fresh())->get('/dashboard')->assertOk()->getContent();
    expect($html)->toContain('data-testid="sidebar-plan"')->and(preg_match('/data-testid="sidebar-plan".*?<strong>(.*?)<\/strong>/s', $html, $m))->toBe(1)
        ->and(in_array(trim($m[1]), ['مجانية', 'احترافية', 'مميزة'], true))->toBeTrue()
        ->and($html)->toContain('aria-label="تسجيل الخروج"');
});

it('the skills sentence puts the real total through the Arabic plural selector', function () {
    app()->setLocale('ar');
    $n = fn (int $t) => MatchNotes::render(['skills_cmp', ['have' => 1, 'total' => $t, 'min' => 3]]);
    expect($n(1))->toContain('1 من مهارة واحدة')->and($n(2))->toContain('مهارتان')->and($n(3))->toContain('3 مهارات')->and($n(11))->toContain('11 مهارة')->and($n(17))->toContain('17 مهارة')
        ->and($n(17))->not->toContain('مهارات')->and($n(100))->toContain('100 مهارة');
    expect(MatchNotes::render(['skills_cmp_few', ['have' => 0, 'total' => 2, 'min' => 3]]))->toContain('مهارتان')->toContain('تُحسب من 3');
    app()->setLocale('en');
    expect(MatchNotes::render(['skills_cmp', ['have' => 1, 'total' => 1, 'min' => 3]]))->toBe('1 of 1 skill the job mentions are in your profile.')
        ->and(MatchNotes::render(['skills_cmp', ['have' => 2, 'total' => 5, 'min' => 3]]))->toBe('2 of 5 skills the job mentions are in your profile.');
});

<?php

use App\Services\Jobs\SalaryParser as P;
use App\Services\Matching\Text;

// Fixtures below are test strings written to exercise the rules, not job data.
it('reads German amounts with dot thousands, decimal comma and the period after the currency', function () {
    expect(P::numberEu('52.000'))->toBe(52000.0)->and(P::numberEu('52 000'))->toBe(52000.0)->and(P::numberEu('3.500,50'))->toBe(3500.5)
        ->and(P::numberEu('45k'))->toBe(45000.0)->and(P::numberEu('45,5k'))->toBe(45500.0)->and(P::numberEu('50,00'))->toBe(50.0)->and(P::numberEu('1,234.5'))->toBeNull();
    $r = P::fromText('Vergütung: zwischen 52.000€ und 85.000€ / Jahr');
    expect($r)->toBe(['min' => 52000, 'max' => 85000, 'currency' => 'EUR', 'period' => 'year']);
    expect(P::fromText('Gehalt 3.500 € brutto pro Monat'))->toBe(['min' => 3500, 'max' => 3500, 'currency' => 'EUR', 'period' => 'month']);
    expect(P::fromText('Attraktive Vergütung (20-40€/h)'))->toBe(['min' => 20, 'max' => 40, 'currency' => 'EUR', 'period' => 'hour']);
    expect(P::fromText('Gehalt: ab 48.000 € jährlich'))->toBe(['min' => 48000, 'max' => null, 'currency' => 'EUR', 'period' => 'year']);
});

it('reads French amounts with space thousands and k€', function () {
    expect(P::fromText('Salaire : de 45 000 à 55 000 € brut par an'))->toBe(['min' => 45000, 'max' => 55000, 'currency' => 'EUR', 'period' => 'year']);
    expect(P::fromText('Rémunération 45k€ par an'))->toBe(['min' => 45000, 'max' => 45000, 'currency' => 'EUR', 'period' => 'year']);
    expect(P::fromText("Salaire jusqu'à 3 200 € par mois"))->toBe(['min' => null, 'max' => 3200, 'currency' => 'EUR', 'period' => 'month']);
    expect(P::fromText('Salaire annuel brut : 60 000 €'))->toBe(['min' => 60000, 'max' => 60000, 'currency' => 'EUR', 'period' => 'year']);
});

it('says nothing when the period, the currency or the meaning is missing, and rejects perks and bonuses', function () {
    expect(P::fromText('Attraktives Gehalt von 52.000€'))->toBeNull();                       // no period
    expect(P::fromText('Nettolohnoptimierung mit monatlichen 50,00€ Sachbezugsgutscheinen'))->toBeNull();
    expect(P::fromText('Bonus von 5.000€ pro Jahr'))->toBeNull();
    expect(P::fromText('Prime de 2 000 € par an'))->toBeNull();
    expect(P::fromText('Chèques repas 9 € par jour'))->toBeNull();
    expect(P::fromText('Nous avons levé 5 millions € en 2024'))->toBeNull();
    expect(P::fromText('Das Gehalt ist verhandelbar'))->toBeNull();
    expect(P::fromText('30 Urlaubstage pro Jahr'))->toBeNull();
});

it('takes the period from a German or French salary sentence', function () {
    expect(P::statedPeriod('Das Jahresgehalt wird individuell vereinbart'))->toBe('year');
    expect(P::statedPeriod('Salaire mensuel selon profil'))->toBe('month');
    expect(P::statedPeriod('Gehalt nach Absprache'))->toBeNull();
});

it('leaves English parsing as it was', function () {
    expect(P::fromText('Salary: US$120,000 - US$150,000 per year'))->toBe(['min' => 120000, 'max' => 150000, 'currency' => 'USD', 'period' => 'year']);
    expect(P::fromText('We pay 50 EUR'))->toBeNull();
});

it('spots German and French skills only where ESCO documents the label, and keeps technical names', function () {
    $de = array_keys(Text::skills('Wir suchen Erfahrung mit Datenanalyse und agilem Projektmanagement. Du kannst in Teams arbeiten. PHP und Laravel.'));
    expect($de)->toContain('data analysis', 'project management', 'teamwork', 'php', 'laravel');
    $fr = array_keys(Text::skills("Vous savez travailler en équipe, s'adapter au changement et gérer le temps. Gestion de projets et analyse de données. Docker."));
    expect($fr)->toContain('teamwork', 'adaptability', 'time management', 'project management', 'data analysis', 'docker');
    // not documented: stays unknown, no guess
    expect(array_keys(Text::skills('Teamfähigkeit, Führungsstärke, Verhandlungsgeschick, compétences en négociation, esprit d équipe')))->toBe([]);
});

it('does not read word fragments around accented letters or other scripts as skills', function () {
    expect(array_keys(Text::skills('Atender com excelência nos canais')))->not->toContain('excel');
    expect(array_keys(Text::skills('good team player良好的沟通能力')))->toContain('teamwork');
    expect(array_keys(Text::skills("deadlines/time management.\u{202F} thrive")))->toContain('time management');
});

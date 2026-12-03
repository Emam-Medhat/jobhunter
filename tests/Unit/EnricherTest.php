<?php

use App\Services\Sources\Enricher;

it('derives country and city from location text', function (string $loc, ?string $country, ?string $city) {
    expect(Enricher::place($loc))->toBe(['country' => $country, 'city' => $city]);
})->with([
    ['Dubai, UAE', 'United Arab Emirates', 'Dubai'],
    ['Cairo, Egypt', 'Egypt', 'Cairo'],
    ['Berlin, Germany', 'Germany', 'Berlin'],
    ['Worldwide', null, null],
    ['Europe', null, null],
    ['Germany', 'Germany', null],
    ['Remote', null, null],
    ['New York, NY, United States', 'United States', 'New York'],
]);

it('infers experience level from the title', function (string $t, ?string $lvl) {
    expect(Enricher::experience($t))->toBe($lvl);
})->with([
    ['Senior PHP Developer', 'senior'], ['Junior Laravel Dev', 'junior'], ['Engineering Manager', 'lead'], ['Software Engineering Intern', 'internship'],
    ['Staff Engineer', 'lead'], ['PHP Developer', null], ['Mid-level Backend Engineer', 'mid'],
]);

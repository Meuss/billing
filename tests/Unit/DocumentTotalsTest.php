<?php

use App\Domain\Documents\DocumentTotals;

function hoursSection(?string $hours, ?int $rate = 12000): array
{
    return ['title' => 'Design', 'bullets' => '', 'pricing' => 'hours', 'hours' => $hours, 'rate_cents' => $rate, 'amount_cents' => null];
}

function fixedSection(?int $cents): array
{
    return ['title' => 'Design', 'bullets' => '', 'pricing' => 'fixed', 'hours' => null, 'rate_cents' => null, 'amount_cents' => $cents];
}

function cost(int $cents, string $frequency): array
{
    return ['description' => 'Hosting', 'amount_cents' => $cents, 'frequency' => $frequency];
}

test('a section is priced by hours or a fixed amount', function (array $section, ?int $cents) {
    expect(DocumentTotals::sectionCents($section))->toBe($cents);
})->with([
    '12 h' => [fn () => hoursSection('12'), 144000],
    '1.5 h' => [fn () => hoursSection('1.5'), 18000],
    'fixed' => [fn () => fixedSection(50000), 50000],
    'fixed reduction' => [fn () => fixedSection(-5000), -5000],
    'no hours' => [fn () => hoursSection(null), null],
    'empty hours' => [fn () => hoursSection(''), null],
    'no rate' => [fn () => hoursSection('2', null), null],
    'no amount' => [fn () => fixedSection(null), null],
]);

test('one-off costs join the work and yearly costs stay apart', function () {
    $totals = DocumentTotals::for(
        [hoursSection('12'), fixedSection(50000), hoursSection(null)],
        [cost(10000, 'one_off'), cost(18000, 'yearly'), cost(2000, 'yearly')],
    );

    expect($totals->oneOffCents)->toBe(204000)->and($totals->yearlyCents)->toBe(20000);
});

test('each total is rounded to 5 centimes', function () {
    $totals = DocumentTotals::for([fixedSection(10002)], [cost(10003, 'yearly')]);

    expect($totals->oneOffCents)->toBe(10000)->and($totals->yearlyCents)->toBe(10005);
});

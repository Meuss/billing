<?php

use App\Domain\Documents\EstimatePdf;
use App\Domain\Documents\EstimateService;
use App\Enums\Language;
use App\Models\Client;
use App\Models\Estimate;
use App\Models\User;
use App\Settings\BillingSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00')));

/** 12 h at CHF 120 (1'440.00), a fixed 500.00, one-off cost 60.00, yearly cost 180.00. */
function pdfSampleEstimate(Language $language = Language::Fr, array $changes = []): Estimate
{
    return Estimate::factory()->create([
        'client_id' => Client::factory()->create(['name' => 'Fromagerie Gruyère SA']),
        'title' => 'Refonte du site',
        'language' => $language,
        'summary' => 'Un site plus rapide.',
        'sections' => [
            ['title' => 'Conception', 'bullets' => "Maquettes\n\n  \nDeux cycles", 'pricing' => 'hours', 'hours' => '12', 'rate_cents' => 12000, 'amount_cents' => null],
            ['title' => 'Développement', 'bullets' => '', 'pricing' => 'fixed', 'hours' => null, 'rate_cents' => null, 'amount_cents' => 50000],
        ],
        'costs' => [
            ['description' => 'Police de caractères', 'amount_cents' => 6000, 'frequency' => 'one_off'],
            ['description' => 'Hébergement web', 'amount_cents' => 18000, 'frequency' => 'yearly'],
        ],
        'checklist' => [
            ['label' => 'Traductions', 'state' => 'not_included'],
            ['label' => 'Statistiques', 'state' => 'covered'],
            ['label' => 'Formation', 'state' => 'undecided'],
            ['label' => 'Boutique', 'state' => 'not_relevant'],
        ],
        ...$changes,
    ]);
}

function estimateText(Estimate $estimate, bool $draft = true): string
{
    return pdfText(app(EstimatePdf::class)->render($estimate, $draft));
}

test('pdf prints its labels in the estimate language', function () {
    expect(estimateText(pdfSampleEstimate()))
        ->toContain('devis', 'prestations', 'coûts', 'total du projet', 'une fois', 'total par an', 'non compris', 'fromagerie gruyère sa', 'refonte du site', 'un site plus rapide.');

    expect(estimateText(pdfSampleEstimate(Language::En)))
        ->toContain('estimate', 'work', 'costs', 'one-off total', 'yearly total', 'not included')
        ->not->toContain('devis', 'non compris');
});

test('one-off and yearly totals are separate', function () {
    expect(estimateText(pdfSampleEstimate()))->toContain("chf 1'440.00", 'chf 500.00', "chf 2'000.00", 'chf 180.00')
        ->not->toContain("2'180.00");
});

test('hiding hours keeps the prices', function () {
    expect(estimateText(pdfSampleEstimate()))->toContain('chf 120.00/h');
    expect(estimateText(pdfSampleEstimate(changes: ['show_hours' => false])))
        ->toContain("chf 1'440.00")->not->toContain('chf 120.00/h', 'heures', 'tarif');
});

test('only not-included items are printed', function () {
    expect(estimateText(pdfSampleEstimate()))->toContain('traductions')->not->toContain('statistiques', 'formation', 'boutique');
    expect(estimateText(pdfSampleEstimate(changes: ['checklist' => []])))->not->toContain('non compris');
});

test('empty parts are left out', function () {
    expect(estimateText(pdfSampleEstimate(changes: ['costs' => []])))->not->toContain('coûts', 'total par an');
});

test('an unpriced section shows a dash', function () {
    $text = estimateText(pdfSampleEstimate(changes: ['costs' => [], 'sections' => [
        ['title' => 'Conception', 'bullets' => '', 'pricing' => 'hours', 'hours' => null, 'rate_cents' => 12000, 'amount_cents' => null],
        ['title' => 'Tests', 'bullets' => '', 'pricing' => 'fixed', 'hours' => null, 'rate_cents' => null, 'amount_cents' => 100],
    ]]));

    expect($text)->toContain('—')->not->toContain('chf 0.00');
});

test('blank bullets are skipped and html is printed as text', function () {
    $html = app(EstimatePdf::class)->html(pdfSampleEstimate(changes: ['summary' => '<b>x</b>']), draft: true);

    expect(substr_count($html, 'class="bullet"'))->toBe(3) // Maquettes, Deux cycles, Traductions
        ->and($html)->toContain('&lt;b&gt;x&lt;/b&gt;')->not->toContain('<b>x</b>');
});

test('drafts carry the watermark and sent estimates do not', function () {
    $estimate = pdfSampleEstimate();
    expect(estimateText($estimate))->toContain('brouillon');

    app(EstimateService::class)->markSent($estimate, CarbonImmutable::today());
    expect(estimateText($estimate->fresh(), draft: false))->not->toContain('brouillon')->toContain('e-2026-001', '22.12.2026', "valable jusqu'au 21.01.2027");
});

test('sending stores the pdf and the route serves that file after settings change', function () {
    actingAs(User::factory()->withMfa()->create());
    $estimate = pdfSampleEstimate();

    expect(pdfText(get(route('estimates.pdf', $estimate))->assertOk()->getContent()))->toContain('brouillon');

    app(EstimateService::class)->markSent($estimate, CarbonImmutable::today());
    expect($estimate->fresh()->pdf_path)->toBe('estimates/E-2026-001.pdf');
    Storage::disk('local')->assertExists('estimates/E-2026-001.pdf');

    $settings = app(BillingSettings::class);
    $settings->sender_name = 'Nouveau Nom SA';
    $settings->save();

    $response = get(route('estimates.pdf', $estimate))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toContain('inline', 'E-2026-001.pdf')
        ->and(pdfText($response->getContent()))->toContain('thomas miller')->not->toContain('nouveau nom sa');
});

test('guest cannot open an estimate pdf', function () {
    get(route('estimates.pdf', pdfSampleEstimate()))->assertRedirect();
});

test('both totals stay on the same page', function (int $lines) {
    // At these lengths the page ends between the two totals unless they are kept together.
    $estimate = Estimate::factory()->create([
        'language' => Language::Fr,
        'summary' => implode("\n", array_fill(0, $lines, 'Ligne')),
        'costs' => [['description' => 'Hébergement web', 'amount_cents' => 18000, 'frequency' => 'yearly']],
    ]);
    $pages = (new Parser)->parseContent(app(EstimatePdf::class)->render($estimate, draft: true))->getPages();
    $withTotal = array_values(array_filter($pages, fn ($page): bool => str_contains($page->getText(), 'Total du projet')));

    expect($withTotal)->toHaveCount(1)->and($withTotal[0]->getText())->toContain('Total par an');
})->with([13, 14]);

/** Page index => text of an estimate with one section per bullet count; bullets read "Point {section}.{n}." */
function bulletPages(array $counts): array
{
    $estimate = Estimate::factory()->create(['sections' => array_map(fn (int $count, int $i): array => [
        'title' => "Partie {$i}", 'pricing' => 'fixed', 'hours' => null, 'rate_cents' => null, 'amount_cents' => 10000,
        'bullets' => implode("\n", array_map(fn (int $n): string => "Point {$i}.{$n}.", range(1, $count))),
    ], $counts, array_keys($counts))]);
    $pages = (new Parser)->parseContent(app(EstimatePdf::class)->render($estimate, draft: true))->getPages();

    return array_map(fn ($page): string => $page->getText(), $pages);
}

test('a section longer than a page continues on the next ones', function () {
    // The parser also finds text printed off the paper, so check how many bullets each page holds.
    $perPage = array_map(fn (string $text): int => preg_match_all('/Point 0\.\d+\./', $text), bulletPages([100]));

    expect(array_sum($perPage))->toBe(100)->and(max($perPage))->toBeLessThan(55);
});

test('a section title stays with its first bullet', function (int $count) {
    foreach (bulletPages(array_fill(0, 4, $count)) as $text) {
        foreach (range(0, 3) as $i) {
            expect(str_contains($text, "Partie {$i}"))->toBe(str_contains($text, "Point {$i}.1."), "Section {$i} is separated from its first bullet");
        }
    }
})->with([5, 6, 7, 8, 9, 10, 12, 14]);

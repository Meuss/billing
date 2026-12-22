<?php

use App\Domain\Documents\ContractPdf;
use App\Domain\Documents\ContractService;
use App\Enums\Language;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Estimate;
use App\Models\User;
use App\Settings\BillingSettings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;
use Smalot\PdfParser\Parser;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00')));

function pdfSampleContract(Language $language = Language::Fr, array $changes = []): Contract
{
    $estimate = Estimate::factory()->create([
        'client_id' => Client::factory()->create(['name' => 'Fromagerie Gruyère SA']),
        'title' => 'Refonte du site',
        'summary' => 'Un site plus rapide.',
        'language' => $language,
        'costs' => [['description' => 'Serveur web', 'amount_cents' => 18000, 'frequency' => 'yearly']],
        'checklist' => [['label' => 'Traductions', 'state' => 'not_included']],
    ]);

    return Contract::factory()->create([
        'estimate_id' => $estimate,
        'starts_on' => '2027-01-05',
        'delivers_on' => '2027-03-31',
        'clauses' => [['title' => 'Acompte', 'body' => 'Trente pour cent.'], ['title' => 'Clause vide', 'body' => '']],
        ...$changes,
    ])->fresh();
}

function contractText(Contract $contract, bool $draft = true): string
{
    return pdfText(app(ContractPdf::class)->render($contract, $draft));
}

test('pdf follows the agreed order in both languages', function (Language $language, array $order) {
    $html = strip_tags(preg_replace('#<style>.*?</style>#s', '', app(ContractPdf::class)->html(pdfSampleContract($language), draft: true)));
    $position = -1;
    foreach ($order as $label) {
        $found = mb_strpos($html, $label, $position + 1);
        expect($found)->not->toBeFalse("\"$label\" is missing or out of order");
        $position = $found;
    }
})->with([
    'fr' => [Language::Fr, ['Entre', 'Fromagerie Gruyère SA', 'Un site plus rapide.', 'Prestations', 'Coûts', 'Total du projet', 'Total par an', 'Non compris', 'Début', '05.01.2027', 'Livraison', '31.03.2027', 'Conditions', 'Acompte', 'Lieu et date', 'Signature']],
    'en' => [Language::En, ['Between', 'Fromagerie Gruyère SA', 'Un site plus rapide.', 'Work', 'Costs', 'One-off total', 'Yearly total', 'Not included', 'Start', '05.01.2027', 'Delivery', '31.03.2027', 'Terms', 'Acompte', 'Place and date', 'Signature']],
]);

test('both parties are named and each has a signature line', function () {
    $html = app(ContractPdf::class)->html(pdfSampleContract(), draft: true);

    expect(substr_count($html, 'class="sign"'))->toBe(2)
        ->and(contractText(pdfSampleContract()))->toContain('thomas miller', 'fromagerie gruyère sa');
});

test('clauses without text and absent dates are left out', function () {
    expect(contractText(pdfSampleContract()))->toContain('trente pour cent.')->not->toContain('clause vide');

    expect(contractText(pdfSampleContract(changes: ['clauses' => [['title' => 'Clause vide', 'body' => null]], 'starts_on' => null, 'delivers_on' => null])))
        ->not->toContain('conditions', 'clause vide', 'début', 'livraison');
});

test('long clauses flow over pages and the signatures stay together', function () {
    $clauses = array_map(fn (int $n): array => [
        'title' => "Clause {$n}",
        'body' => str_repeat('Le client et le prestataire conviennent de ce point en toute bonne foi. ', 25)."\nFin de clause {$n}.",
    ], range(1, 8));
    $pages = (new Parser)->parseContent(app(ContractPdf::class)->render(pdfSampleContract(changes: ['clauses' => $clauses]), draft: true))->getPages();
    $text = array_map(fn ($page): string => mb_strtolower(preg_replace('/\s+/u', ' ', $page->getText())), $pages);

    expect(count($pages))->toBeGreaterThan(2);
    foreach (range(1, 8) as $n) {
        expect(implode(' ', $text))->toContain("fin de clause {$n}.");
    }
    expect(substr_count(end($text), 'lieu et date'))->toBe(2)->and(substr_count(end($text), 'signature'))->toBe(2);
});

test('sending stores the pdf and the route serves that file after settings change', function () {
    actingAs(User::factory()->withMfa()->create());
    $contract = pdfSampleContract();
    expect(pdfText(get(route('contracts.pdf', $contract))->assertOk()->getContent()))->toContain('brouillon');

    app(ContractService::class)->markSent($contract, CarbonImmutable::today());
    expect($contract->fresh()->pdf_path)->toBe('contracts/C-2026-001.pdf');
    Storage::disk('local')->assertExists('contracts/C-2026-001.pdf');

    $settings = app(BillingSettings::class);
    $settings->sender_name = 'Nouveau Nom SA';
    $settings->save();

    $response = get(route('contracts.pdf', $contract))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect($response->headers->get('Content-Disposition'))->toContain('inline', 'C-2026-001.pdf')
        ->and(pdfText($response->getContent()))->toContain('thomas miller', 'c-2026-001')->not->toContain('nouveau nom sa', 'brouillon');
});

test('guest cannot open a contract pdf', function () {
    get(route('contracts.pdf', pdfSampleContract()))->assertRedirect();
});

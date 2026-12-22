<?php

use App\Domain\Documents\EstimateService;
use App\Domain\Documents\EstimateWarnings;
use App\Enums\EstimateStatus;
use App\Enums\Language;
use App\Models\Client;
use App\Models\Estimate;
use App\Settings\DocumentSettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00')));

function estimating(): EstimateService
{
    return app(EstimateService::class);
}

function draftEstimate(?Client $client = null, Language $language = Language::En): Estimate
{
    return estimating()->createDraft($client ?? Client::factory()->create(), 'New website', $language);
}

function sentEstimate(string $on = '2026-12-22'): Estimate
{
    $estimate = draftEstimate();
    estimating()->markSent($estimate, CarbonImmutable::parse($on));

    return $estimate->fresh();
}

test('a new draft starts with the default sections and an undecided checklist in its language', function () {
    $estimate = draftEstimate(language: Language::Fr)->fresh();

    expect($estimate->status)->toBe(EstimateStatus::Draft)
        ->and($estimate->number)->toBeNull()
        ->and($estimate->show_hours)->toBeTrue()
        ->and(array_column($estimate->sections, 'title'))->toBe(['Design', 'Développement', 'Tests et mise en ligne', 'Gestion de projet'])
        ->and($estimate->sections[0])->toEqual(['title' => 'Design', 'bullets' => '', 'pricing' => 'hours', 'hours' => null, 'rate_cents' => 12000, 'amount_cents' => null])
        ->and($estimate->costs)->toBe([])
        ->and($estimate->checklist)->toHaveCount(20)
        ->and($estimate->checklist[0])->toEqual(['label' => 'Hébergement', 'state' => 'undecided']);
});

test('later settings changes leave an existing estimate alone', function () {
    $estimate = draftEstimate();
    $settings = app(DocumentSettings::class);
    $settings->default_sections = [];
    $settings->default_checklist = [];
    $settings->save();

    expect($estimate->fresh()->sections)->toHaveCount(4)->and($estimate->fresh()->checklist)->toHaveCount(20);
});

test('numbers run per year from 001', function () {
    expect(sentEstimate()->number)->toBe('E-2026-001')->and(sentEstimate()->number)->toBe('E-2026-002');

    $this->travelTo(CarbonImmutable::parse('2027-01-04 12:00'));
    expect(sentEstimate('2027-01-04')->number)->toBe('E-2027-001');
});

test('validity defaults to 30 days after the sent date', function () {
    expect(sentEstimate()->valid_until->toDateString())->toBe('2027-01-21');

    $estimate = draftEstimate();
    estimating()->update($estimate, ['valid_until' => '2027-03-01']);
    estimating()->markSent($estimate, CarbonImmutable::today());
    expect($estimate->fresh()->valid_until->toDateString())->toBe('2027-03-01');
});

test('sending is refused when the estimate makes no sense', function (array $changes, string $sentOn) {
    $estimate = draftEstimate();
    estimating()->update($estimate, $changes);

    expect(fn () => estimating()->markSent($estimate, CarbonImmutable::parse($sentOn)))->toThrow(DomainException::class);
    expect($estimate->fresh()->number)->toBeNull();
})->with([
    'future date' => [[], '2026-12-23'],
    'no sections' => [['sections' => []], '2026-12-22'],
    'validity before the sent date' => [['valid_until' => '2026-12-01'], '2026-12-22'],
    'negative total' => [['sections' => [['title' => 'Discount', 'bullets' => '', 'pricing' => 'fixed', 'hours' => null, 'rate_cents' => null, 'amount_cents' => -100]]], '2026-12-22'],
]);

test('warnings name undecided items and unpriced sections', function () {
    $estimate = draftEstimate();
    expect(EstimateWarnings::for($estimate->sections, $estimate->checklist))->toHaveCount(24)
        ->toContain('No price: Design', 'Not decided: Domain name');

    expect(EstimateWarnings::for([], [
        ['label' => 'Hosting', 'state' => 'covered'], ['label' => 'SEO', 'state' => 'not_included'], ['label' => 'Email', 'state' => 'not_relevant'],
    ]))->toBe([]);
});

test('accept and decline need a sent estimate and a sensible date', function () {
    expect(fn () => estimating()->accept(draftEstimate(), CarbonImmutable::today()))->toThrow(DomainException::class);

    $estimate = sentEstimate('2026-12-20');
    expect(fn () => estimating()->accept($estimate, CarbonImmutable::parse('2026-12-19')))->toThrow(DomainException::class)
        ->and(fn () => estimating()->decline($estimate, CarbonImmutable::parse('2026-12-23')))->toThrow(DomainException::class);

    estimating()->accept($estimate, CarbonImmutable::parse('2026-12-21'));
    expect($estimate->fresh()->status)->toBe(EstimateStatus::Accepted)
        ->and($estimate->fresh()->decided_on->toDateString())->toBe('2026-12-21')
        ->and(fn () => estimating()->decline($estimate, CarbonImmutable::today()))->toThrow(DomainException::class);

    $declined = sentEstimate();
    estimating()->decline($declined, CarbonImmutable::today());
    expect($declined->fresh()->status)->toBe(EstimateStatus::Declined);
});

test('sending is undone when the pdf cannot be saved', function () {
    $estimate = draftEstimate();
    $disk = Mockery::mock(Filesystem::class);
    $disk->shouldReceive('put')->andReturnFalse();
    Storage::shouldReceive('disk')->andReturn($disk);

    expect(fn () => estimating()->markSent($estimate, CarbonImmutable::today()))->toThrow(DomainException::class, 'The PDF could not be saved.');
    expect($estimate->fresh()->status)->toBe(EstimateStatus::Draft)->and($estimate->fresh()->number)->toBeNull();
});

test('a sent estimate is frozen', function () {
    $estimate = sentEstimate();

    expect(fn () => estimating()->update($estimate, ['title' => 'Other']))->toThrow(DomainException::class)
        ->and(fn () => $estimate->fresh()->update(['sections' => []]))->toThrow(DomainException::class)
        ->and(fn () => estimating()->deleteDraft($estimate))->toThrow(DomainException::class)
        ->and(fn () => $estimate->fresh()->delete())->toThrow(DomainException::class);
});

test('update keeps the client and language', function () {
    $estimate = draftEstimate();
    estimating()->update($estimate, ['title' => 'Shop', 'language' => 'fr', 'client_id' => Client::factory()->create()->id]);

    expect($estimate->fresh()->title)->toBe('Shop')
        ->and($estimate->fresh()->language)->toBe(Language::En)
        ->and($estimate->fresh()->client_id)->toBe($estimate->client_id);
});

test('duplicate copies the content into a new draft', function () {
    $estimate = draftEstimate();
    $checklist = $estimate->checklist;
    $checklist[0]['state'] = 'not_included';
    estimating()->update($estimate, ['summary' => 'Short', 'show_hours' => false, 'valid_until' => '2027-01-10', 'checklist' => $checklist,
        'costs' => [['description' => 'Hosting', 'amount_cents' => 18000, 'frequency' => 'yearly']]]);
    estimating()->markSent($estimate, CarbonImmutable::today());
    $copy = estimating()->duplicate($estimate->fresh())->fresh();

    expect($copy->status)->toBe(EstimateStatus::Draft)
        ->and([$copy->number, $copy->sent_on, $copy->decided_on, $copy->valid_until, $copy->pdf_path])->toBe([null, null, null, null, null])
        ->and($copy->only(['client_id', 'title', 'summary', 'show_hours', 'sections', 'costs', 'checklist']))
        ->toEqual($estimate->fresh()->only(['client_id', 'title', 'summary', 'show_hours', 'sections', 'costs', 'checklist']))
        ->and($copy->checklist[0]['state'])->toBe('not_included')
        ->and($copy->checklist[1]['state'])->toBe('undecided');
});

test('a draft can be deleted, a client with an estimate cannot', function () {
    $client = Client::factory()->create();
    $estimate = draftEstimate($client);

    expect($client->canBeDeleted())->toBeFalse()
        ->and(fn () => $client->delete())->toThrow(DomainException::class);

    estimating()->deleteDraft($estimate);
    expect(Estimate::count())->toBe(0)->and($client->canBeDeleted())->toBeTrue();
});

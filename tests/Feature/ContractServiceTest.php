<?php

use App\Domain\Documents\ContractService;
use App\Domain\Documents\ContractWarnings;
use App\Domain\Documents\EstimateService;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\Estimate;
use App\Settings\DocumentSettings;
use Carbon\CarbonImmutable;

beforeEach(fn () => $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00')));

function contracting(): ContractService
{
    return app(ContractService::class);
}

function acceptedEstimate(): Estimate
{
    $estimate = Estimate::factory()->create([
        'summary' => 'Court',
        'show_hours' => false,
        'costs' => [['description' => 'Hébergement', 'amount_cents' => 18000, 'frequency' => 'yearly']],
        'checklist' => [['label' => 'SEO', 'state' => 'not_included']],
    ]);
    app(EstimateService::class)->markSent($estimate, CarbonImmutable::today());
    app(EstimateService::class)->accept($estimate, CarbonImmutable::today());

    return $estimate->fresh();
}

function draftContract(): Contract
{
    return contracting()->createFromEstimate(acceptedEstimate())->fresh();
}

test('only an accepted estimate can create a contract, and only once', function () {
    expect(fn () => contracting()->createFromEstimate(Estimate::factory()->create()))->toThrow(DomainException::class);

    $estimate = acceptedEstimate();
    contracting()->createFromEstimate($estimate);
    expect(fn () => contracting()->createFromEstimate($estimate->fresh()))->toThrow(DomainException::class);
    expect(Contract::count())->toBe(1);
});

test('a contract copies the estimate and takes its clauses from settings', function () {
    $estimate = acceptedEstimate();
    $contract = contracting()->createFromEstimate($estimate)->fresh();
    $fields = ['client_id', 'title', 'language', 'summary', 'sections', 'costs', 'checklist', 'show_hours'];

    expect($contract->only($fields))->toEqual($estimate->only($fields))
        ->and($contract->totals())->toEqual($estimate->totals())
        ->and($contract->status)->toBe(ContractStatus::Draft)
        ->and($contract->clauses)->toHaveCount(8)
        ->and($contract->clauses[0])->toEqual(['title' => 'Paiement', 'body' => '']);

    $settings = app(DocumentSettings::class);
    $settings->default_clauses = [];
    $settings->save();
    expect($contract->fresh()->clauses)->toHaveCount(8);
});

test('the agreed scope cannot change, even in a draft', function () {
    $contract = draftContract();

    expect(fn () => $contract->update(['sections' => []]))->toThrow(DomainException::class);

    contracting()->update($contract->fresh(), ['title' => 'Other', 'costs' => [], 'starts_on' => '2027-01-05', 'clauses' => [['title' => 'Paiement', 'body' => 'À 30 jours.']]]);
    $contract->refresh();
    expect($contract->title)->toBe('New website')
        ->and($contract->costs)->toHaveCount(1)
        ->and($contract->starts_on->toDateString())->toBe('2027-01-05')
        ->and($contract->clauses)->toEqual([['title' => 'Paiement', 'body' => 'À 30 jours.']]);
});

test('delivery before the start is refused', function () {
    expect(fn () => contracting()->update(draftContract(), ['starts_on' => '2027-02-01', 'delivers_on' => '2027-01-31']))->toThrow(DomainException::class);
});

test('contracts have their own numbers and empty clauses do not block sending', function () {
    $contract = draftContract();
    contracting()->markSent($contract, CarbonImmutable::today());

    expect($contract->fresh()->number)->toBe('C-2026-001')
        ->and($contract->fresh()->status)->toBe(ContractStatus::Sent)
        ->and(acceptedEstimate()->number)->toBe('E-2026-002');
});

test('warnings name clauses without text', function () {
    expect(ContractWarnings::for([['title' => 'Payment', 'body' => " \n"], ['title' => 'Liability', 'body' => 'Text']]))->toBe(['No text: Payment']);
});

test('sign and cancel follow the statuses', function () {
    $contract = draftContract();
    expect(fn () => contracting()->markSigned($contract, CarbonImmutable::today()))->toThrow(DomainException::class)
        ->and(fn () => contracting()->cancel($contract, CarbonImmutable::today()))->toThrow(DomainException::class);

    contracting()->markSent($contract, CarbonImmutable::today());
    expect(fn () => contracting()->markSigned($contract, CarbonImmutable::parse('2026-12-21')))->toThrow(DomainException::class);
    contracting()->markSigned($contract, CarbonImmutable::today());
    expect($contract->fresh()->status)->toBe(ContractStatus::Signed)
        ->and($contract->fresh()->signed_on->toDateString())->toBe('2026-12-22')
        ->and(fn () => contracting()->cancel($contract, CarbonImmutable::today()))->toThrow(DomainException::class);
});

test('a sent contract is frozen', function () {
    $contract = draftContract();
    contracting()->markSent($contract, CarbonImmutable::today());

    expect(fn () => contracting()->update($contract, ['clauses' => []]))->toThrow(DomainException::class)
        ->and(fn () => $contract->fresh()->update(['starts_on' => '2027-01-01']))->toThrow(DomainException::class)
        ->and(fn () => contracting()->deleteDraft($contract))->toThrow(DomainException::class)
        ->and(fn () => $contract->fresh()->delete())->toThrow(DomainException::class);
});

test('deleting a draft frees the estimate, cancelling does not', function () {
    $contract = draftContract();
    $estimate = $contract->estimate;
    contracting()->deleteDraft($contract);

    $second = contracting()->createFromEstimate($estimate->fresh());
    contracting()->markSent($second, CarbonImmutable::today());
    contracting()->cancel($second, CarbonImmutable::today());

    expect($second->fresh()->status)->toBe(ContractStatus::Cancelled)
        ->and($second->fresh()->cancelled_on->toDateString())->toBe('2026-12-22')
        ->and(fn () => contracting()->createFromEstimate($estimate->fresh()))->toThrow(DomainException::class);
});

test('a client with a contract cannot be deleted', function () {
    $client = draftContract()->client;

    expect($client->canBeDeleted())->toBeFalse()->and(fn () => $client->delete())->toThrow(DomainException::class);
});

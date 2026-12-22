<?php

namespace App\Domain\Documents;

use App\Enums\ChecklistState;
use App\Enums\EstimateStatus;
use App\Enums\Language;
use App\Enums\SectionPricing;
use App\Models\Client;
use App\Models\Estimate;
use App\Settings\BillingSettings;
use App\Settings\DocumentSettings;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** The Estimate lifecycle. Every change runs in one transaction and throws DomainException on a rule violation. */
class EstimateService
{
    use ChecksDocuments;

    public const VALIDITY_DAYS = 30;

    private const EDITABLE = ['title', 'summary', 'sections', 'costs', 'checklist', 'show_hours', 'valid_until'];

    public function __construct(
        private DocumentSettings $documents,
        private BillingSettings $billing,
        private DocumentNumberGenerator $numbers,
        private EstimatePdf $pdf,
    ) {}

    public function createDraft(Client $client, string $title, Language $language): Estimate
    {
        return Estimate::create([
            'client_id' => $client->getKey(),
            'title' => $title,
            'language' => $language,
            'sections' => array_map(fn (string $name): array => [
                'title' => $name,
                'bullets' => '',
                'pricing' => SectionPricing::Hours->value,
                'hours' => null,
                'rate_cents' => $this->billing->default_rate_cents,
                'amount_cents' => null,
            ], $this->documents->sectionsFor($language)),
            'costs' => [],
            'checklist' => array_map(
                fn (string $label): array => ['label' => $label, 'state' => ChecklistState::Undecided->value],
                $this->documents->checklistFor($language),
            ),
        ]);
    }

    /**
     * The Client and language stay as created: the starting texts depend on them.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Estimate $estimate, array $data): void
    {
        DB::transaction(function () use ($estimate, $data): void {
            $this->lock($estimate, EstimateStatus::Draft);
            $estimate->update(Arr::only($data, self::EDITABLE));
        });
    }

    public function markSent(Estimate $estimate, CarbonImmutable $sentOn): void
    {
        DB::transaction(function () use ($estimate, $sentOn): void {
            $this->lock($estimate, EstimateStatus::Draft);
            $this->assertNotFuture($sentOn);
            $sentOn = $sentOn->startOfDay();

            if ($estimate->sections === []) {
                throw new DomainException('An estimate needs at least one section.');
            }
            $totals = $estimate->totals();
            if ($totals->oneOffCents < 0 || $totals->yearlyCents < 0) {
                throw new DomainException('A total cannot be negative.');
            }
            if ($estimate->valid_until?->lessThan($sentOn)) {
                throw new DomainException('The validity date cannot be earlier than the sent date.');
            }

            $estimate->forceFill([
                'status' => EstimateStatus::Sent,
                'number' => $this->numbers->next(Estimate::class, 'E', $sentOn->year),
                'sent_on' => $sentOn,
                'valid_until' => $estimate->valid_until ?? $sentOn->addDays(self::VALIDITY_DAYS),
            ])->save();

            // Inside the transaction: an Estimate is never sent without its stored PDF.
            $this->pdf->store($estimate);
        });
    }

    public function accept(Estimate $estimate, CarbonImmutable $on): void
    {
        $this->decide($estimate, EstimateStatus::Accepted, $on);
    }

    public function decline(Estimate $estimate, CarbonImmutable $on): void
    {
        $this->decide($estimate, EstimateStatus::Declined, $on);
    }

    /** A new draft with the same content; the validity date is left to be set again. */
    public function duplicate(Estimate $estimate): Estimate
    {
        return Estimate::create($estimate->only([
            'client_id', 'title', 'language', 'summary', 'sections', 'costs', 'checklist', 'show_hours',
        ]));
    }

    public function deleteDraft(Estimate $estimate): void
    {
        DB::transaction(function () use ($estimate): void {
            $this->lock($estimate, EstimateStatus::Draft);
            $estimate->delete();
        });
    }

    private function decide(Estimate $estimate, EstimateStatus $decision, CarbonImmutable $on): void
    {
        DB::transaction(function () use ($estimate, $decision, $on): void {
            $this->lock($estimate, EstimateStatus::Sent);
            $this->assertAfterSent($estimate, $on);
            $estimate->forceFill(['status' => $decision, 'decided_on' => $on->startOfDay()])->save();
        });
    }
}

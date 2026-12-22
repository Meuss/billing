<?php

namespace App\Domain\Documents;

use App\Enums\ContractStatus;
use App\Enums\EstimateStatus;
use App\Models\Contract;
use App\Models\Estimate;
use App\Settings\DocumentSettings;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/** The Contract lifecycle. Every change runs in one transaction and throws DomainException on a rule violation. */
class ContractService
{
    use ChecksDocuments;

    /** The scope is what the Client agreed to in the Estimate, so it is not editable. */
    private const EDITABLE = ['starts_on', 'delivers_on', 'clauses'];

    public function __construct(
        private DocumentSettings $documents,
        private DocumentNumberGenerator $numbers,
        private ContractPdf $pdf,
    ) {}

    public function createFromEstimate(Estimate $estimate): Contract
    {
        return DB::transaction(function () use ($estimate): Contract {
            $this->lock($estimate, EstimateStatus::Accepted);
            if ($estimate->contract()->exists()) {
                throw new DomainException('This estimate already has a contract.');
            }

            return Contract::create([
                ...$estimate->only(['client_id', 'title', 'language', 'summary', 'sections', 'costs', 'checklist', 'show_hours']),
                'estimate_id' => $estimate->getKey(),
                'clauses' => $this->documents->clausesFor($estimate->language),
            ]);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(Contract $contract, array $data): void
    {
        DB::transaction(function () use ($contract, $data): void {
            $this->lock($contract, ContractStatus::Draft);
            $contract->fill(Arr::only($data, self::EDITABLE));
            if ($contract->starts_on && $contract->delivers_on?->lessThan($contract->starts_on)) {
                throw new DomainException('The delivery date cannot be earlier than the start date.');
            }
            $contract->save();
        });
    }

    public function markSent(Contract $contract, CarbonImmutable $sentOn): void
    {
        DB::transaction(function () use ($contract, $sentOn): void {
            $this->lock($contract, ContractStatus::Draft);
            $this->assertNotFuture($sentOn);

            $contract->forceFill([
                'status' => ContractStatus::Sent,
                'number' => $this->numbers->next(Contract::class, 'C', $sentOn->year),
                'sent_on' => $sentOn->startOfDay(),
            ])->save();

            // Inside the transaction: a Contract is never sent without its stored PDF.
            $this->pdf->store($contract);
        });
    }

    public function markSigned(Contract $contract, CarbonImmutable $on): void
    {
        $this->close($contract, ContractStatus::Signed, 'signed_on', $on);
    }

    /** Keeps the number and PDF; the Estimate cannot create another Contract, but can be duplicated. */
    public function cancel(Contract $contract, CarbonImmutable $on): void
    {
        $this->close($contract, ContractStatus::Cancelled, 'cancelled_on', $on);
    }

    public function deleteDraft(Contract $contract): void
    {
        DB::transaction(function () use ($contract): void {
            $this->lock($contract, ContractStatus::Draft);
            $contract->delete();
        });
    }

    private function close(Contract $contract, ContractStatus $status, string $dateField, CarbonImmutable $on): void
    {
        DB::transaction(function () use ($contract, $status, $dateField, $on): void {
            $this->lock($contract, ContractStatus::Sent);
            $this->assertAfterSent($contract, $on);
            $contract->forceFill(['status' => $status, $dateField => $on->startOfDay()])->save();
        });
    }
}

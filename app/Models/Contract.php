<?php

namespace App\Models;

use App\Domain\Documents\DocumentTotals;
use App\Enums\ContractStatus;
use App\Enums\Language;
use Database\Factories\ContractFactory;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Created from an accepted Estimate; lifecycle changes go through App\Domain\Documents\ContractService. */
#[Fillable(['estimate_id', 'client_id', 'title', 'language', 'summary', 'sections', 'costs', 'checklist', 'show_hours', 'clauses', 'starts_on', 'delivers_on'])]
class Contract extends Model
{
    /** @use HasFactory<ContractFactory> */
    use HasFactory;

    /** Copied from the Estimate and never changed. */
    private const AGREED = ['estimate_id', 'client_id', 'title', 'language', 'summary', 'sections', 'costs', 'checklist', 'show_hours'];

    /** Also frozen once a Contract leaves draft; status, signed/cancelled dates and the PDF path may still change. */
    private const LOCKED_WHEN_SENT = ['number', 'clauses', 'starts_on', 'delivers_on', 'sent_on'];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'status' => ContractStatus::class,
            'language' => Language::class,
            'sections' => 'array',
            'costs' => 'array',
            'checklist' => 'array',
            'clauses' => 'array',
            'show_hours' => 'boolean',
            'starts_on' => 'date',
            'delivers_on' => 'date',
            'sent_on' => 'date',
            'signed_on' => 'date',
            'cancelled_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Contract $contract): void {
            if ($contract->isDirty(self::AGREED)) {
                throw new DomainException('The agreed scope of a contract cannot be changed.');
            }
            if ($contract->getOriginal('status') !== ContractStatus::Draft && $contract->isDirty(self::LOCKED_WHEN_SENT)) {
                throw new DomainException('Only a draft contract can be changed.');
            }
        });

        static::deleting(function (Contract $contract): void {
            if ($contract->getOriginal('status') !== ContractStatus::Draft) {
                throw new DomainException('Only a draft contract can be deleted.');
            }
        });
    }

    public function estimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function isDraft(): bool
    {
        return $this->status === ContractStatus::Draft;
    }

    public function totals(): DocumentTotals
    {
        return DocumentTotals::for($this->sections, $this->costs);
    }
}

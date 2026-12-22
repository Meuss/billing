<?php

namespace App\Models;

use App\Domain\Documents\DocumentTotals;
use App\Enums\EstimateStatus;
use App\Enums\Language;
use Database\Factories\EstimateFactory;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Lifecycle changes go through App\Domain\Documents\EstimateService. */
#[Fillable(['client_id', 'title', 'language', 'summary', 'sections', 'costs', 'checklist', 'show_hours', 'valid_until'])]
class Estimate extends Model
{
    /** @use HasFactory<EstimateFactory> */
    use HasFactory;

    /** Fields frozen once an Estimate leaves draft; status, decision date and the PDF path may still change. */
    private const LOCKED_WHEN_SENT = ['client_id', 'number', 'title', 'language', 'summary', 'sections', 'costs', 'checklist', 'show_hours', 'valid_until', 'sent_on'];

    protected $attributes = ['status' => 'draft', 'show_hours' => true];

    protected function casts(): array
    {
        return [
            'status' => EstimateStatus::class,
            'language' => Language::class,
            'sections' => 'array',
            'costs' => 'array',
            'checklist' => 'array',
            'show_hours' => 'boolean',
            'valid_until' => 'date',
            'sent_on' => 'date',
            'decided_on' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (Estimate $estimate): void {
            if ($estimate->getOriginal('status') !== EstimateStatus::Draft && $estimate->isDirty(self::LOCKED_WHEN_SENT)) {
                throw new DomainException('Only a draft estimate can be changed.');
            }
        });

        static::deleting(function (Estimate $estimate): void {
            if ($estimate->getOriginal('status') !== EstimateStatus::Draft) {
                throw new DomainException('Only a draft estimate can be deleted.');
            }
        });
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function contract(): HasOne
    {
        return $this->hasOne(Contract::class);
    }

    public function isDraft(): bool
    {
        return $this->status === EstimateStatus::Draft;
    }

    public function totals(): DocumentTotals
    {
        return DocumentTotals::for($this->sections, $this->costs);
    }
}

<?php

namespace App\Domain\Documents;

use App\Domain\Invoicing\Money;
use App\Enums\CostFrequency;
use App\Enums\SectionPricing;

/** One-off and yearly totals of an Estimate or Contract, each rounded to 5 centimes and never added together. */
final readonly class DocumentTotals
{
    public function __construct(public int $oneOffCents, public int $yearlyCents) {}

    /**
     * @param  list<array<string, mixed>>  $sections
     * @param  list<array<string, mixed>>  $costs
     */
    public static function for(array $sections, array $costs): self
    {
        $work = array_sum(array_map(fn (array $section): int => self::sectionCents($section) ?? 0, $sections));
        $costsOf = fn (CostFrequency $frequency): int => array_sum(array_column(
            array_filter($costs, fn (array $cost): bool => $cost['frequency'] === $frequency->value),
            'amount_cents',
        ));

        return new self(
            Money::toNearestFiveCents($work + $costsOf(CostFrequency::OneOff)),
            Money::toNearestFiveCents($costsOf(CostFrequency::Yearly)),
        );
    }

    /**
     * Null while the section has no price.
     *
     * @param  array<string, mixed>  $section
     */
    public static function sectionCents(array $section): ?int
    {
        if ($section['pricing'] === SectionPricing::Fixed->value) {
            return $section['amount_cents'];
        }

        return blank($section['hours']) || $section['rate_cents'] === null
            ? null
            : Money::forQuantity((string) $section['hours'], $section['rate_cents']);
    }
}

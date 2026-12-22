<?php

namespace App\Enums;

enum SectionPricing: string
{
    case Hours = 'hours';
    case Fixed = 'fixed';

    public function label(): string
    {
        return match ($this) {
            self::Hours => 'Hours × rate',
            self::Fixed => 'Fixed amount',
        };
    }
}

<?php

namespace App\Enums;

enum CostFrequency: string
{
    case OneOff = 'one_off';
    case Yearly = 'yearly';

    public function label(): string
    {
        return match ($this) {
            self::OneOff => 'One-off',
            self::Yearly => 'Yearly',
        };
    }
}

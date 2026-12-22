<?php

namespace App\Enums;

/** Only NotIncluded is printed on the PDF. */
enum ChecklistState: string
{
    case Undecided = 'undecided';
    case Covered = 'covered';
    case NotIncluded = 'not_included';
    case NotRelevant = 'not_relevant';

    public function label(): string
    {
        return match ($this) {
            self::Undecided => 'Undecided',
            self::Covered => 'Covered',
            self::NotIncluded => 'Not included',
            self::NotRelevant => 'Not relevant',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Undecided => 'warning',
            self::Covered => 'success',
            self::NotIncluded => 'danger',
            self::NotRelevant => 'gray',
        };
    }
}

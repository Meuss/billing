<?php

namespace App\Domain\Documents;

use App\Enums\ChecklistState;

/** What may have been forgotten. Shown as reminders; never blocks sending. */
class EstimateWarnings
{
    /**
     * @param  list<array<string, mixed>>  $sections
     * @param  list<array<string, mixed>>  $checklist
     * @return list<string>
     */
    public static function for(array $sections, array $checklist): array
    {
        $warnings = [];
        foreach ($sections as $section) {
            if (DocumentTotals::sectionCents($section) === null) {
                $warnings[] = 'No price: '.$section['title'];
            }
        }
        foreach ($checklist as $item) {
            if ($item['state'] === ChecklistState::Undecided->value) {
                $warnings[] = 'Not decided: '.$item['label'];
            }
        }

        return $warnings;
    }
}

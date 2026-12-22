<?php

namespace App\Domain\Documents;

/** Clauses that would be left out of the PDF. Shown as reminders; never blocks sending. */
class ContractWarnings
{
    /**
     * @param  list<array{title: string, body: ?string}>  $clauses
     * @return list<string>
     */
    public static function for(array $clauses): array
    {
        return array_values(array_map(
            fn (array $clause): string => 'No text: '.$clause['title'],
            array_filter($clauses, fn (array $clause): bool => blank($clause['body'])),
        ));
    }
}

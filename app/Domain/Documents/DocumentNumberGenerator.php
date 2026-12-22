<?php

namespace App\Domain\Documents;

use Illuminate\Database\Eloquent\Model;

/** Numbers "E-YYYY-NNN" and "C-YYYY-NNN", restarting each year. Call inside the transaction that assigns the number. */
class DocumentNumberGenerator
{
    /** @param class-string<Model> $model */
    public function next(string $model, string $prefix, int $year): string
    {
        // Locks the year's numbered documents so two concurrent sends cannot draw the same number.
        $last = $model::query()
            ->where('number', 'like', "{$prefix}-{$year}-%")
            ->lockForUpdate()
            ->pluck('number')
            ->map(fn (string $number): int => (int) substr($number, strlen("{$prefix}-{$year}-")))
            ->max();

        return sprintf('%s-%d-%03d', $prefix, $year, ($last ?? 0) + 1);
    }
}

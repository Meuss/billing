<?php

namespace Database\Factories;

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\Estimate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Drafts only, with the content of their Estimate; send and sign through ContractService.
 *
 * @extends Factory<Contract>
 */
class ContractFactory extends Factory
{
    public function definition(): array
    {
        $copied = fn (string $field): \Closure => fn (array $attributes): mixed => Estimate::find($attributes['estimate_id'])->{$field};

        return [
            'estimate_id' => Estimate::factory(),
            'status' => ContractStatus::Draft,
            ...collect(['client_id', 'title', 'language', 'summary', 'sections', 'costs', 'checklist', 'show_hours'])
                ->mapWithKeys(fn (string $field): array => [$field => $copied($field)])->all(),
            'clauses' => [['title' => 'Paiement', 'body' => 'À 30 jours.']],
        ];
    }
}

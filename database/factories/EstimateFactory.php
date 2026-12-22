<?php

namespace Database\Factories;

use App\Enums\EstimateStatus;
use App\Enums\Language;
use App\Models\Client;
use App\Models\Estimate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Drafts only; send and decide through EstimateService so numbering and freezing apply.
 *
 * @extends Factory<Estimate>
 */
class EstimateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'client_id' => Client::factory(),
            'title' => 'New website',
            'status' => EstimateStatus::Draft,
            'language' => Language::Fr,
            'sections' => [['title' => 'Design', 'bullets' => "Maquettes\nPrototype", 'pricing' => 'hours', 'hours' => '12', 'rate_cents' => 12000, 'amount_cents' => null]],
            'costs' => [],
            'checklist' => [],
        ];
    }
}

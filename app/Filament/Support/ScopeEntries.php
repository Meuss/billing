<?php

namespace App\Filament\Support;

use App\Domain\Documents\DocumentTotals;
use App\Enums\ChecklistState;
use App\Enums\CostFrequency;
use App\Models\Contract;
use App\Models\Estimate;
use App\Support\Chf;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;

/** Read-only Work, Costs, totals and exclusions of an Estimate or Contract. */
class ScopeEntries
{
    /** @return list<Section> */
    public static function make(): array
    {
        return [
            Section::make('Work')->schema([
                RepeatableEntry::make('scope_sections')->hiddenLabel()->columns(4)
                    ->state(fn (Estimate|Contract $record): array => array_map(fn (array $section): array => [
                        'title' => $section['title'],
                        'bullets' => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $section['bullets'])))),
                        'price' => ($cents = DocumentTotals::sectionCents($section)) === null ? null : Chf::format($cents),
                    ], $record->sections))
                    ->schema([
                        TextEntry::make('title')->hiddenLabel()->weight('bold'),
                        TextEntry::make('bullets')->hiddenLabel()->bulleted()->placeholder('-')->columnSpan(2),
                        TextEntry::make('price')->hiddenLabel()->placeholder('No price')->alignEnd(),
                    ]),
            ]),
            Section::make('Costs')->visible(fn (Estimate|Contract $record): bool => $record->costs !== [])->schema([
                RepeatableEntry::make('scope_costs')->hiddenLabel()->columns(4)
                    ->state(fn (Estimate|Contract $record): array => array_map(fn (array $cost): array => [
                        'description' => $cost['description'],
                        'frequency' => CostFrequency::from($cost['frequency'])->label(),
                        'price' => Chf::format($cost['amount_cents']),
                    ], $record->costs))
                    ->schema([
                        TextEntry::make('description')->hiddenLabel()->columnSpan(2),
                        TextEntry::make('frequency')->hiddenLabel(),
                        TextEntry::make('price')->hiddenLabel()->alignEnd(),
                    ]),
            ]),
            Section::make('Totals')->columns(3)->schema([
                TextEntry::make('scope_one_off')->label('One-off total')->weight('bold')
                    ->state(fn (Estimate|Contract $record): string => Chf::format($record->totals()->oneOffCents)),
                TextEntry::make('scope_yearly')->label('Yearly total')
                    ->state(fn (Estimate|Contract $record): string => Chf::format($record->totals()->yearlyCents)),
                TextEntry::make('scope_excluded')->label('Not included')->placeholder('-')->listWithLineBreaks()
                    ->state(fn (Estimate|Contract $record): array => array_column(array_filter(
                        $record->checklist,
                        fn (array $item): bool => $item['state'] === ChecklistState::NotIncluded->value,
                    ), 'label')),
            ]),
        ];
    }
}

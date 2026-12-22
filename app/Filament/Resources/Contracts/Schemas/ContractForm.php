<?php

namespace App\Filament\Resources\Contracts\Schemas;

use App\Domain\Documents\ContractWarnings;
use App\Filament\Support\Lifecycle;
use App\Filament\Support\ScopeEntries;
use App\Models\Contract;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/** Dates and clauses of a draft; the scope agreed in the Estimate is shown read-only. */
class ContractForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Contract')->columns(2)->schema([
                TextEntry::make('client_name')->label('Client')->state(fn (Contract $record): string => $record->client->name),
                TextEntry::make('contract_title')->label('Title')->state(fn (Contract $record): string => $record->title),
                DatePicker::make('starts_on')->label('Start date'),
                DatePicker::make('delivers_on')->label('Delivery date')->afterOrEqual('starts_on'),
            ]),
            Section::make('Clauses')->description('Clauses without text are left out of the PDF.')->schema([
                TextEntry::make('warnings')->label('Still open')->color('warning')->placeholder('Nothing')
                    ->state(fn (Get $get): ?Htmlable => ($warnings = ContractWarnings::for(static::clauses($get('clauses')))) === [] ? null : Lifecycle::lines($warnings)),
                Repeater::make('clauses')
                    ->hiddenLabel()
                    ->addActionLabel('Add clause')
                    ->defaultItems(0)
                    ->collapsible()
                    ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
                    ->schema([
                        TextInput::make('title')->required()->maxLength(255)->live(onBlur: true),
                        Textarea::make('body')->label('Text')->rows(4)->live(onBlur: true),
                    ]),
            ]),
            Section::make('Agreed scope')
                ->description('Copied from the estimate. To change it, duplicate the estimate and have the new one accepted.')
                ->schema(ScopeEntries::make()),
        ]);
    }

    /**
     * Form state, saved or not, → stored clauses.
     *
     * @return list<array{title: string, body: string}>
     */
    public static function clauses(?array $state): array
    {
        return array_map(fn (array $clause): array => [
            'title' => (string) ($clause['title'] ?? ''),
            'body' => (string) ($clause['body'] ?? ''),
        ], array_values($state ?? []));
    }
}

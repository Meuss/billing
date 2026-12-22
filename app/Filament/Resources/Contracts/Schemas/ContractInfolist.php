<?php

namespace App\Filament\Resources\Contracts\Schemas;

use App\Enums\ContractStatus;
use App\Filament\Resources\Estimates\EstimateResource;
use App\Filament\Support\ScopeEntries;
use App\Models\Contract;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ContractInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Contract')->columns(4)->schema([
                TextEntry::make('number')->placeholder('Draft'),
                TextEntry::make('client.name')->label('Client'),
                TextEntry::make('title'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (ContractStatus $state): string => $state->label())
                    ->color(fn (ContractStatus $state): string => $state->color()),
                TextEntry::make('estimate.number')->label('Estimate')
                    ->url(fn (Contract $record): string => EstimateResource::getUrl('view', ['record' => $record->estimate_id])),
                TextEntry::make('starts_on')->label('Start')->date('d.m.Y')->placeholder('-'),
                TextEntry::make('delivers_on')->label('Delivery')->date('d.m.Y')->placeholder('-'),
                TextEntry::make('sent_on')->label('Sent')->date('d.m.Y')->placeholder('-'),
                TextEntry::make('signed_on')->label('Signed')->date('d.m.Y')->placeholder('-'),
                TextEntry::make('cancelled_on')->label('Cancelled')->date('d.m.Y')->placeholder('-'),
                TextEntry::make('summary')->placeholder('-')->columnSpanFull(),
            ]),
            ...ScopeEntries::make(),
            Section::make('Clauses')->schema([
                RepeatableEntry::make('clauses')->hiddenLabel()->schema([
                    TextEntry::make('title')->hiddenLabel()->weight('bold'),
                    TextEntry::make('body')->hiddenLabel()->placeholder('No text: left out of the PDF'),
                ]),
            ]),
        ]);
    }
}

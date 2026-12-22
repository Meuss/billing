<?php

namespace App\Filament\Resources\Estimates\Schemas;

use App\Enums\EstimateStatus;
use App\Filament\Support\ScopeEntries;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EstimateInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Estimate')->columns(4)->schema([
                TextEntry::make('number')->placeholder('Draft'),
                TextEntry::make('client.name')->label('Client'),
                TextEntry::make('title'),
                TextEntry::make('status')->badge()
                    ->formatStateUsing(fn (EstimateStatus $state): string => $state->label())
                    ->color(fn (EstimateStatus $state): string => $state->color()),
                TextEntry::make('sent_on')->label('Sent')->date('d.m.Y')->placeholder('-'),
                TextEntry::make('valid_until')->label('Valid until')->date('d.m.Y')->placeholder('-'),
                TextEntry::make('decided_on')->label('Decided')->date('d.m.Y')->placeholder('-'),
                TextEntry::make('language')->label('PDF language')->formatStateUsing(fn ($state): string => $state->label()),
                TextEntry::make('summary')->placeholder('-')->columnSpanFull(),
            ]),
            ...ScopeEntries::make(),
        ]);
    }
}

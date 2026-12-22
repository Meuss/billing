<?php

namespace App\Filament\Resources\Contracts\Tables;

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Support\Chf;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContractsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('client'))
            // Drafts first, then the most recently sent.
            ->defaultSort(fn (Builder $query) => $query->orderByRaw('sent_on is null desc')->orderByDesc('sent_on')->orderByDesc('id'))
            ->columns([
                TextColumn::make('number')->placeholder('Draft')->searchable()->sortable(),
                TextColumn::make('client.name')->label('Client')->searchable()->sortable(),
                TextColumn::make('title')->searchable(),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (ContractStatus $state): string => $state->label())
                    ->color(fn (ContractStatus $state): string => $state->color()),
                TextColumn::make('sent_on')->label('Sent')->date('d.m.Y')->placeholder('-')->sortable(),
                TextColumn::make('one_off_total')->label('One-off')->alignEnd()
                    ->state(fn (Contract $record): int => $record->totals()->oneOffCents)
                    ->formatStateUsing(fn (int $state): string => Chf::format($state)),
                TextColumn::make('yearly_total')->label('Yearly')->alignEnd()
                    ->state(fn (Contract $record): int => $record->totals()->yearlyCents)
                    ->formatStateUsing(fn (int $state): string => Chf::format($state)),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(ContractStatus::cases())->mapWithKeys(fn (ContractStatus $status): array => [$status->value => $status->label()])->all()),
                SelectFilter::make('client')->relationship('client', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->hidden(fn (Contract $record): bool => ! $record->isDraft()),
            ]);
    }
}

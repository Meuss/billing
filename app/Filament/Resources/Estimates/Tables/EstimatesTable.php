<?php

namespace App\Filament\Resources\Estimates\Tables;

use App\Enums\EstimateStatus;
use App\Models\Estimate;
use App\Support\Chf;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class EstimatesTable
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
                    ->formatStateUsing(fn (EstimateStatus $state): string => $state->label())
                    ->color(fn (EstimateStatus $state): string => $state->color()),
                TextColumn::make('sent_on')->label('Sent')->date('d.m.Y')->placeholder('-')->sortable(),
                TextColumn::make('one_off_total')->label('One-off')->alignEnd()
                    ->state(fn (Estimate $record): int => $record->totals()->oneOffCents)
                    ->formatStateUsing(fn (int $state): string => Chf::format($state)),
                TextColumn::make('yearly_total')->label('Yearly')->alignEnd()
                    ->state(fn (Estimate $record): int => $record->totals()->yearlyCents)
                    ->formatStateUsing(fn (int $state): string => Chf::format($state)),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(EstimateStatus::cases())->mapWithKeys(fn (EstimateStatus $status): array => [$status->value => $status->label()])->all()),
                SelectFilter::make('client')->relationship('client', 'name')->searchable()->preload(),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make()->hidden(fn (Estimate $record): bool => ! $record->isDraft()),
            ]);
    }
}

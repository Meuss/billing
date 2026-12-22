<?php

namespace App\Filament\Resources\Tasks\RelationManagers;

use App\Filament\Resources\Tasks\Schemas\TimeEntryForm;
use App\Filament\Support\RefreshesWithClock;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Support\Hours;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class TimeEntriesRelationManager extends RelationManager
{
    use RefreshesWithClock;

    protected static string $relationship = 'timeEntries';

    protected static ?string $title = 'Time entries';

    // Relation managers are read-only on View pages by default; these are meant to be worked in.
    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return TimeEntryForm::configure($schema);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitle(fn (TimeEntry $record): string => filled($record->description) ? $record->description : $record->started_at->format('d.m.Y H:i'))
            ->defaultSort('started_at', 'desc')
            ->columns([
                TextColumn::make('started_at')->label('Start')->dateTime('d.m.Y H:i')->sortable(),
                TextColumn::make('ended_at')->label('End')->dateTime('d.m.Y H:i'),
                TextColumn::make('duration_minutes')->label('Duration')->state(fn (TimeEntry $record): string => Hours::format($record->duration_minutes)),
                TextColumn::make('description')->limit(80)->placeholder('-'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->using(fn (array $data, Action $action): Model => $this->guarded($action, function () use ($data): TimeEntry {
                        /** @var Task $task */
                        $task = $this->getOwnerRecord();
                        $entry = TimeEntryForm::build($data);
                        $entry->task_id = $task->getKey();
                        $entry->save();

                        return $entry;
                    })),
            ])
            ->recordActions([
                EditAction::make()
                    ->mutateRecordDataUsing(fn (array $data, TimeEntry $record): array => $data + TimeEntryForm::state($record))
                    ->using(fn (TimeEntry $record, array $data, Action $action): Model => $this->guarded($action, function () use ($record, $data): TimeEntry {
                        $built = TimeEntryForm::build($data);
                        $record->update([
                            'started_at' => $built->started_at,
                            'duration_minutes' => $built->duration_minutes,
                            'description' => $built->description,
                        ]);

                        return $record;
                    })),
                DeleteAction::make()
                    ->action(fn (TimeEntry $record, Action $action) => $this->guarded($action, function () use ($record, $action): void {
                        $record->delete();
                        $action->success();
                    })),
            ]);
    }

    /** Run a write, turning a refused (billed Task) write into a danger notification instead of a 500. */
    protected function guarded(Action $action, \Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $action->halt();
        }

        return null;
    }
}

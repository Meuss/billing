<?php

namespace App\Filament\Resources\Tasks\Pages;

use App\Domain\Time\TaskClock;
use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\ClockActions;
use App\Filament\Resources\Tasks\TaskResource;
use App\Filament\Support\RefreshesWithClock;
use App\Models\Task;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;

class ViewTask extends ViewRecord
{
    use RefreshesWithClock;

    protected static string $resource = TaskResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...ClockActions::make(),
            Action::make('markAsDone')
                ->label('Mark as done')
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->visible(fn (Task $record): bool => in_array($record->status, [TaskStatus::Todo, TaskStatus::InProgress], true))
                ->action(fn (Task $record) => $record->update(['status' => TaskStatus::Done]))
                ->successNotificationTitle('Task marked as done'),
            // Not "cancel": Filament uses that name for closing modals.
            Action::make('cancelTask')
                ->label('Cancel task')
                ->icon(Heroicon::OutlinedXCircle)
                ->color('gray')
                ->visible(fn (Task $record): bool => ! in_array($record->status, [TaskStatus::Billed, TaskStatus::Cancelled], true)
                    && ! app(TaskClock::class)->isRunningOn($record))
                ->action(fn (Task $record) => $record->update(['status' => TaskStatus::Cancelled]))
                ->successNotificationTitle('Task cancelled'),
            EditAction::make(),
        ];
    }
}

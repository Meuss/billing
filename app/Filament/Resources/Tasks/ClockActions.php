<?php

namespace App\Filament\Resources\Tasks;

use App\Domain\Time\TaskClock;
use App\Enums\TaskStatus;
use App\Models\Task;
use DomainException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Livewire\Component;

/** Start and Stop, shared by the Task page and Task rows. The form behind Stop lives in the clock bar. */
class ClockActions
{
    /** @return array<Action> */
    public static function make(bool $short = false): array
    {
        return [
            Action::make('startClock')
                ->label($short ? 'Start' : 'Start clock')
                ->icon(Heroicon::OutlinedPlay)
                ->visible(fn (Task $record): bool => ! in_array($record->status, [TaskStatus::Billed, TaskStatus::Cancelled], true)
                    && $record->runningClock === null)
                ->action(function (Task $record, Component $livewire): void {
                    try {
                        app(TaskClock::class)->start($record);
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }

                    $record->unsetRelation('runningClock');
                    // Also after a refusal: this page was out of date.
                    $livewire->dispatch('clock-changed');
                }),
            Action::make('stopClock')
                ->label($short ? 'Stop' : 'Stop clock')
                ->icon(Heroicon::Stop)
                ->visible(fn (Task $record): bool => $record->runningClock !== null)
                ->action(fn (Component $livewire) => $livewire->dispatch('stop-clock')),
        ];
    }
}

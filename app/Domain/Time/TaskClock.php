<?php

namespace App\Domain\Time;

use App\Models\RunningClock;
use App\Models\Task;
use App\Models\TimeEntry;
use DomainException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/** Starts and ends the single running clock. */
class TaskClock
{
    public function running(): ?RunningClock
    {
        return RunningClock::query()->with('task.project.client')->first();
    }

    public function isRunningOn(Task $task): bool
    {
        return RunningClock::query()->where('task_id', $task->getKey())->exists();
    }

    public function start(Task $task): RunningClock
    {
        try {
            return DB::transaction(function () use ($task): RunningClock {
                // Locked so the Task cannot be billed or cancelled in between.
                TimeEntryGuard::assertCanAdd(Task::query()->lockForUpdate()->findOrFail($task->getKey()));

                return RunningClock::create(['task_id' => $task->getKey(), 'started_at' => now()]);
            });
        } catch (UniqueConstraintViolationException) {
            $name = $this->running()?->task->name;

            throw new DomainException($name === null
                ? 'Another clock was running. Try again.'
                : "The clock is already running on “{$name}”. Stop it first.");
        }
    }

    /** Saves the reviewed entry and ends the clock together: neither happens without the other. */
    public function stop(int $clockId, TimeEntry $entry): TimeEntry
    {
        return DB::transaction(function () use ($clockId, $entry): TimeEntry {
            $clock = $this->lock($clockId);
            $entry->task_id = $clock->task_id;
            $entry->save();
            $clock->delete();

            return $entry;
        });
    }

    public function discard(int $clockId): void
    {
        DB::transaction(fn () => $this->lock($clockId)->delete());
    }

    private function lock(int $clockId): RunningClock
    {
        return RunningClock::query()->lockForUpdate()->find($clockId)
            ?? throw new DomainException('This clock was already stopped.');
    }
}

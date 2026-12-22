<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The clock running on a Task. The table holds one row at most; stopping it deletes the row. */
#[Fillable(['task_id', 'started_at'])]
class RunningClock extends Model
{
    protected function casts(): array
    {
        return ['started_at' => 'datetime'];
    }

    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    public function elapsedSeconds(): int
    {
        return max(0, (int) $this->started_at->diffInSeconds(now()));
    }
}

{{-- No box of its own (display: contents), so the bar can stick to the top of the page. --}}
<div class="clock-bar-root">
    @if ($clock)
        @php($elapsed = $clock->elapsedSeconds())
        <div
            wire:key="clock-{{ $clock->getKey() }}"
            class="clock-bar"
            x-data="taskClock(@js(['id' => $clock->getKey(), 'elapsed' => $elapsed, 'task' => $clock->task->name, 'icon' => asset('brand/favicon-running.svg')]))"
        >
            <span class="clock-bar-dot" aria-hidden="true"></span>
            <span class="clock-bar-time" role="timer" aria-label="Elapsed time" wire:ignore x-text="time">{{ sprintf('%d:%02d:%02d', intdiv($elapsed, 3600), intdiv($elapsed, 60) % 60, $elapsed % 60) }}</span>
            <span class="clock-bar-task">
                <a href="{{ \App\Filament\Resources\Tasks\TaskResource::getUrl('view', ['record' => $clock->task]) }}">{{ $clock->task->name }}</a>
                <span class="clock-bar-project">{{ $clock->task->project->name }} · {{ $clock->task->project->client->name }}</span>
            </span>
            <span class="clock-bar-actions">
                {{ $this->discardAction }}
                {{ $this->stopAction }}
            </span>
        </div>
    @endif

    <x-filament-actions::modals />
</div>

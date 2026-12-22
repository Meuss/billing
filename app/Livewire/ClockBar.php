<?php

namespace App\Livewire;

use App\Domain\Time\TaskClock;
use App\Filament\Resources\Tasks\Schemas\TimeEntryForm;
use App\Filament\Support\RefreshesWithClock;
use App\Models\RunningClock;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/** The running clock, on every page: the Task, the elapsed time, Stop and Discard. */
class ClockBar extends Component implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;
    use RefreshesWithClock;

    /** The clock the open dialog is about: another tab may have replaced it since. */
    #[Locked]
    public ?int $clockId = null;

    public function boot(): void
    {
        abort_unless(Filament::auth()->check(), 403);
    }

    #[On('stop-clock')]
    public function openStop(): void
    {
        $this->mountAction('stop');
    }

    public function stopAction(): Action
    {
        return Action::make('stop')
            ->label('Stop')
            ->icon(Heroicon::Stop)
            ->modalHeading(fn (): string => 'Log time on '.($this->clock()?->task->name ?? 'this task'))
            ->modalSubmitActionLabel('Save time entry')
            ->modalCancelActionLabel('Keep running')
            ->schema(fn (Schema $schema): Schema => TimeEntryForm::configure($schema))
            ->fillForm(function (): array {
                $clock = $this->remember();

                return $clock ? TimeEntryForm::stateForClock($clock) : [];
            })
            ->action(fn (array $data, Action $action) => $this->end(
                $action,
                fn (TaskClock $clock) => $clock->stop((int) $this->clockId, TimeEntryForm::build($data)),
                'Time logged',
            ));
    }

    public function discardAction(): Action
    {
        return Action::make('discard')
            ->label('Discard')
            ->color('gray')
            ->link()
            ->requiresConfirmation()
            ->modalHeading('Discard this clock?')
            ->modalDescription('The elapsed time will not be logged.')
            ->modalSubmitActionLabel('Discard')
            ->mountUsing(fn () => $this->remember())
            ->action(fn (Action $action) => $this->end(
                $action,
                fn (TaskClock $clock) => $clock->discard((int) $this->clockId),
                'Clock discarded',
            ));
    }

    public function render(): View
    {
        return view('livewire.clock-bar', ['clock' => $this->clock()]);
    }

    private function clock(): ?RunningClock
    {
        return app(TaskClock::class)->running();
    }

    private function remember(): ?RunningClock
    {
        $clock = $this->clock();
        $this->clockId = $clock?->getKey();

        return $clock;
    }

    /** A refusal becomes a message and leaves the dialog open, so nothing typed is lost. */
    private function end(Action $action, Closure $callback, string $message): void
    {
        try {
            $callback(app(TaskClock::class));
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $action->halt();
        }

        Notification::make()->success()->title($message)->send();
        $this->dispatch('clock-changed');
    }
}

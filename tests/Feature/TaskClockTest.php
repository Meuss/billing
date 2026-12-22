<?php

use App\Domain\Invoicing\InvoiceService;
use App\Domain\Time\TaskClock;
use App\Enums\TaskStatus;
use App\Filament\Resources\Tasks\Pages\EditTask;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Filament\Resources\Tasks\Pages\ViewTask;
use App\Livewire\ClockBar;
use App\Models\Invoice;
use App\Models\RunningClock;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

beforeEach(function () {
    actingAs(User::factory()->withMfa()->create());
    $this->travelTo(CarbonImmutable::parse('2026-11-23 09:04:10'));
});

function clock(): TaskClock
{
    return app(TaskClock::class);
}

test('a clock starts from the task page and keeps the exact start', function () {
    $task = Task::factory()->create();

    Livewire::test(ViewTask::class, ['record' => $task->getKey()])
        ->callAction('startClock')
        ->assertDispatched('clock-changed')
        ->assertActionHidden('startClock')
        ->assertActionVisible('stopClock');

    expect(RunningClock::sole())
        ->task_id->toBe($task->getKey())
        ->started_at->toDateTimeString()->toBe('2026-11-23 09:04:10');
});

test('a clock starts from the task list', function () {
    $task = Task::factory()->create();

    Livewire::test(ListTasks::class)->callAction(TestAction::make('startClock')->table($task));

    expect(RunningClock::sole()->task_id)->toBe($task->getKey());
});

test('a second clock is refused with a message', function () {
    $first = Task::factory()->create(['name' => 'First']);
    clock()->start($first);

    Livewire::test(ViewTask::class, ['record' => Task::factory()->create()->getKey()])
        ->callAction('startClock')
        ->assertNotified('The clock is already running on “First”. Stop it first.');

    expect(RunningClock::sole()->task_id)->toBe($first->getKey());
});

test('the database allows one clock only', function () {
    RunningClock::create(['task_id' => Task::factory()->create()->getKey(), 'started_at' => now()]);

    expect(fn () => RunningClock::create(['task_id' => Task::factory()->create()->getKey(), 'started_at' => now()]))
        ->toThrow(UniqueConstraintViolationException::class);
});

test('billed and cancelled tasks cannot be clocked', function (TaskStatus $status) {
    $task = Task::factory()->create(['status' => $status]);

    Livewire::test(ViewTask::class, ['record' => $task->getKey()])->assertActionHidden('startClock');

    expect(fn () => clock()->start($task))->toThrow(DomainException::class)
        ->and(RunningClock::count())->toBe(0);
})->with([TaskStatus::Billed, TaskStatus::Cancelled]);

test('a task cannot be cancelled or billed while its clock runs', function () {
    $task = Task::factory()->create(['status' => TaskStatus::InProgress]);
    clock()->start($task);

    Livewire::test(ViewTask::class, ['record' => $task->getKey()])->assertActionHidden('cancelTask');
    Livewire::test(EditTask::class, ['record' => $task->getKey()])
        ->fillForm(['status' => TaskStatus::Cancelled->value])
        ->call('save')
        ->assertHasFormErrors(['status']);

    $invoice = Invoice::factory()->create(['client_id' => $task->project->client_id]);
    expect(fn () => app(InvoiceService::class)->addTask($invoice, $task))->toThrow(DomainException::class, 'clock')
        ->and($task->refresh()->status)->toBe(TaskStatus::InProgress);
});

test('stopping prefills the entry form, and saving logs the time and ends the clock', function () {
    $task = Task::factory()->create();
    clock()->start($task);
    $this->travelTo(CarbonImmutable::parse('2026-11-23 10:01:00'));

    Livewire::test(ClockBar::class)
        ->mountAction('stop')
        ->assertActionDataSet([
            'duration' => 60,
            'started_on' => '2026-11-23',
            'started_time' => '09:00',
            'ended_on' => '2026-11-23',
            'ended_time' => '10:00',
        ])
        ->fillForm(['description' => 'Header layout'])
        ->callMountedAction()
        ->assertActionNotMounted()
        ->assertDispatched('clock-changed');

    expect(TimeEntry::sole())
        ->task_id->toBe($task->getKey())
        ->duration_minutes->toBe(60)
        ->description->toBe('Header layout')
        ->started_at->format('H:i')->toBe('09:00')
        ->and(RunningClock::count())->toBe(0)
        ->and($task->refresh()->status)->toBe(TaskStatus::InProgress);
});

test('the description is optional and the prefilled time can be changed', function () {
    clock()->start(Task::factory()->create());

    Livewire::test(ClockBar::class)
        ->callAction('stop', ['duration' => 30])
        ->assertActionNotMounted();

    expect(TimeEntry::sole())->duration_minutes->toBe(30)->description->toBeNull();
});

test('a clock stopped at once or left on overnight still prefills', function (string $now, int $minutes) {
    clock()->start(Task::factory()->create());
    $this->travelTo(CarbonImmutable::parse($now));

    Livewire::test(ClockBar::class)->callAction('stop')->assertActionNotMounted();

    expect(TimeEntry::sole()->duration_minutes)->toBe($minutes);
})->with([['2026-11-23 09:04:10', 15], ['2026-11-24 09:04:10', 1440]]);

test('closing the form leaves the clock running', function () {
    clock()->start(Task::factory()->create());

    Livewire::test(ClockBar::class)->mountAction('stop')->unmountAction();

    expect(RunningClock::count())->toBe(1)->and(TimeEntry::count())->toBe(0);
});

test('a form left open cannot stop a later clock', function () {
    clock()->start(Task::factory()->create());
    $bar = Livewire::test(ClockBar::class)->mountAction('stop');

    clock()->discard(RunningClock::sole()->getKey());
    clock()->start(Task::factory()->create());

    $bar->callMountedAction()->assertNotified('This clock was already stopped.');

    expect(RunningClock::count())->toBe(1)->and(TimeEntry::count())->toBe(0);
});

test('clock buttons add one query to the task list, not one per row', function () {
    Task::factory()->count(5)->create();
    DB::enableQueryLog();

    Livewire::test(ListTasks::class);

    expect(collect(DB::getQueryLog())->filter(fn (array $q): bool => str_contains($q['query'], 'running_clocks')))->toHaveCount(1);
});

test('discarding ends the clock without an entry', function () {
    clock()->start(Task::factory()->create());

    Livewire::test(ClockBar::class)->callAction('discard')->assertDispatched('clock-changed');

    expect(RunningClock::count())->toBe(0)->and(TimeEntry::count())->toBe(0);
});

test('the bar shows on every page while a clock runs', function () {
    $task = Task::factory()->create(['name' => 'Build the header']);

    get('/')->assertOk()->assertDontSee('taskClock(', false);

    clock()->start($task);
    $this->travel(42)->minutes();

    get('/clients')->assertOk()->assertSee('taskClock(', false)->assertSee('Build the header')->assertSee('0:42:00');
});

test('the task page button opens the stop form in the bar', function () {
    $task = Task::factory()->create();
    clock()->start($task);

    Livewire::test(ViewTask::class, ['record' => $task->getKey()])->callAction('stopClock')->assertDispatched('stop-clock');
    Livewire::test(ClockBar::class)->dispatch('stop-clock')->assertActionMounted('stop');
});

test('the bar refuses a guest', function () {
    auth()->logout();

    Livewire::test(ClockBar::class)->assertForbidden();
});

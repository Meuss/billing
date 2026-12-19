<?php

use App\Domain\Invoicing\InvoiceService;
use App\Enums\TaskStatus;
use App\Filament\Resources\Invoices\Pages\EditInvoice;
use App\Filament\Resources\Invoices\RelationManagers\LinesRelationManager;
use App\Filament\Resources\Projects\Pages\ListProjects;
use App\Filament\Resources\Projects\Pages\ViewProject;
use App\Filament\Resources\Projects\RelationManagers\TasksRelationManager;
use App\Filament\Resources\Tasks\Pages\EditTask;
use App\Filament\Resources\Tasks\Pages\ListTasks;
use App\Filament\Resources\Tasks\Pages\ViewTask;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(fn () => actingAs(User::factory()->withMfa()->create()));

test('an open task is marked as done from its view page', function (TaskStatus $status) {
    $task = Task::factory()->create(['status' => $status]);

    Livewire::test(ViewTask::class, ['record' => $task->id])
        ->assertActionVisible('markAsDone')
        ->callAction('markAsDone')
        ->assertNotified('Task marked as done')
        ->assertActionHidden('markAsDone');

    expect($task->fresh()->status)->toBe(TaskStatus::Done);
})->with([TaskStatus::Todo, TaskStatus::InProgress]);

test('a done, billed or cancelled task does not offer mark as done', function (TaskStatus $status) {
    $task = Task::factory()->create(['status' => $status]);

    Livewire::test(ViewTask::class, ['record' => $task->id])->assertActionHidden('markAsDone');
})->with([TaskStatus::Done, TaskStatus::Billed, TaskStatus::Cancelled]);

test('an unbilled task is cancelled from its view page', function (TaskStatus $status) {
    $task = Task::factory()->create(['status' => $status]);

    Livewire::test(ViewTask::class, ['record' => $task->id])
        ->callAction('cancelTask')
        ->assertNotified('Task cancelled')
        ->assertActionHidden('cancelTask')
        ->assertActionHidden('markAsDone');

    expect($task->fresh()->status)->toBe(TaskStatus::Cancelled);
})->with([TaskStatus::Todo, TaskStatus::InProgress, TaskStatus::Done]);

test('a billed or cancelled task cannot be cancelled', function (TaskStatus $status) {
    $task = Task::factory()->create(['status' => $status]);

    Livewire::test(ViewTask::class, ['record' => $task->id])->assertActionHidden('cancelTask');
})->with([TaskStatus::Billed, TaskStatus::Cancelled]);

test('a cancelled task can be reopened from the edit form', function () {
    $task = Task::factory()->create(['status' => TaskStatus::Cancelled]);

    Livewire::test(EditTask::class, ['record' => $task->id])
        ->assertSchemaStateSet(['status' => TaskStatus::Cancelled->value])
        ->fillForm(['status' => TaskStatus::Todo->value])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($task->fresh()->status)->toBe(TaskStatus::Todo);
});

test('a cancelled task is not offered on an invoice and is refused by the service', function () {
    $task = Task::factory()->create(['name' => 'Dropped feature', 'status' => TaskStatus::Cancelled]);
    $invoice = app(InvoiceService::class)->createDraft($task->project->client);

    Livewire::test(LinesRelationManager::class, ['ownerRecord' => $invoice, 'pageClass' => EditInvoice::class])
        ->mountAction(TestAction::make('addTasks')->table())
        ->assertMountedActionModalDontSee('Dropped feature');

    expect(fn () => app(InvoiceService::class)->addTask($invoice, $task))->toThrow(DomainException::class, 'cancelled');
});

test('a cancelled task takes no new time entries', function () {
    $task = Task::factory()->create(['status' => TaskStatus::Cancelled]);

    expect(fn () => TimeEntry::fromStartAndDuration($task, CarbonImmutable::parse('2026-11-21 09:00'), 30, null)->save())
        ->toThrow(DomainException::class, 'cancelled');
});

test('lists show 25 records per page by default', function () {
    $project = Project::factory()->create();

    Livewire::test(ListTasks::class)->assertSet('tableRecordsPerPage', 25);
    Livewire::test(ListProjects::class)->assertSet('tableRecordsPerPage', 25);
    Livewire::test(TasksRelationManager::class, ['ownerRecord' => $project, 'pageClass' => ViewProject::class])
        ->assertSet('tableRecordsPerPage', 25);
});

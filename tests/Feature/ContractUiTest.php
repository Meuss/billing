<?php

use App\Domain\Documents\ContractService;
use App\Domain\Documents\EstimateService;
use App\Enums\ContractStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Contracts\Pages\EditContract;
use App\Filament\Resources\Contracts\Pages\ListContracts;
use App\Filament\Resources\Contracts\Pages\ViewContract;
use App\Filament\Resources\Estimates\Pages\ViewEstimate;
use App\Models\Contract;
use App\Models\Estimate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Filament\Actions\Testing\TestAction;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-22 12:00'));
    actingAs(User::factory()->withMfa()->create());
    $this->undoRepeaterFake = Repeater::fake();
});

afterEach(fn () => ($this->undoRepeaterFake)());

function uiSentContract(): Contract
{
    $contract = Contract::factory()->create()->fresh();
    app(ContractService::class)->markSent($contract, CarbonImmutable::today());

    return $contract->fresh();
}

test('create contract appears on an accepted estimate only, then links to the contract', function () {
    $estimate = Estimate::factory()->create()->fresh();
    $view = fn () => Livewire::test(ViewEstimate::class, ['record' => $estimate->id]);
    $view()->assertActionHidden('createContract')->assertActionHidden('viewContract');

    app(EstimateService::class)->markSent($estimate, CarbonImmutable::today());
    $view()->assertActionHidden('createContract');

    app(EstimateService::class)->accept($estimate, CarbonImmutable::today());
    $page = $view()->assertActionVisible('createContract')->callAction('createContract');
    $contract = Contract::sole();
    $page->assertRedirect(EditContract::getUrl(['record' => $contract]));

    $view()->assertActionHidden('createContract')
        ->assertActionVisible('viewContract')
        ->assertActionHasUrl('viewContract', ViewContract::getUrl(['record' => $contract]));
});

test('contracts cannot be created on their own', function () {
    expect(ContractResource::canCreate())->toBeFalse();
});

test('the edit page shows the scope and saves dates and clauses', function () {
    $contract = Contract::factory()->create();

    Livewire::test(EditContract::class, ['record' => $contract->id])
        ->assertSee('Maquettes')
        ->assertSee("CHF 1'440.00")
        ->fillForm(['starts_on' => '2027-01-05', 'delivers_on' => '2027-02-05', 'clauses' => [['title' => 'Paiement', 'body' => 'À 10 jours.'], ['title' => 'Litiges', 'body' => null]]])
        ->assertSee('No text: Litiges')
        ->call('save')
        ->assertHasNoFormErrors();

    $contract->refresh();
    expect($contract->starts_on->toDateString())->toBe('2027-01-05')
        ->and($contract->delivers_on->toDateString())->toBe('2027-02-05')
        ->and($contract->clauses)->toEqual([['title' => 'Paiement', 'body' => 'À 10 jours.'], ['title' => 'Litiges', 'body' => '']]);

    Livewire::test(EditContract::class, ['record' => $contract->id])
        ->fillForm(['delivers_on' => '2027-01-01'])
        ->call('save')
        ->assertHasFormErrors(['delivers_on']);
});

test('mark as sent lists empty clauses and saves unsaved edits first', function () {
    $contract = Contract::factory()->create();

    Livewire::test(EditContract::class, ['record' => $contract->id])
        ->fillForm(['clauses' => [['title' => 'Litiges', 'body' => '']]])
        ->mountAction('markSent')
        ->assertMountedActionModalSee('No text: Litiges')
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertRedirect(ViewContract::getUrl(['record' => $contract]));

    expect($contract->fresh()->status)->toBe(ContractStatus::Sent)
        ->and($contract->fresh()->clauses)->toEqual([['title' => 'Litiges', 'body' => '']]);
});

test('mark as sent points out an invalid form', function () {
    $contract = Contract::factory()->create();

    Livewire::test(EditContract::class, ['record' => $contract->id])
        ->fillForm(['clauses' => [['title' => '', 'body' => 'Texte']]])
        ->callAction('markSent', data: ['sent_on' => '2026-12-22'])
        ->assertHasErrors(['data.clauses.0.title'])
        ->assertNotified('Fix the highlighted fields first')
        ->assertActionNotMounted();
    expect($contract->fresh()->status)->toBe(ContractStatus::Draft);
});

test('actions appear only in their statuses', function () {
    $draft = Contract::factory()->create();
    Livewire::test(ViewContract::class, ['record' => $draft->id])
        ->assertActionVisible('edit')->assertActionVisible('previewPdf')->assertActionVisible('markSent')->assertActionVisible('deleteDraft')
        ->assertActionHidden('downloadPdf')->assertActionHidden('markSigned')->assertActionHidden('cancelContract');

    $sent = uiSentContract();
    Livewire::test(ViewContract::class, ['record' => $sent->id])
        ->assertActionHidden('edit')->assertActionHidden('previewPdf')->assertActionHidden('markSent')->assertActionHidden('deleteDraft')
        ->assertActionVisible('downloadPdf')->assertActionVisible('cancelContract')
        ->callAction('markSigned', data: ['on' => '2026-12-22'])
        ->assertHasNoActionErrors();
    expect($sent->fresh()->status)->toBe(ContractStatus::Signed);

    Livewire::test(ViewContract::class, ['record' => $sent->id])->assertActionHidden('markSigned')->assertActionHidden('cancelContract');
    $this->get(EditContract::getUrl(['record' => $sent]))->assertForbidden();
});

test('cancel and delete', function () {
    $sent = uiSentContract();
    Livewire::test(ViewContract::class, ['record' => $sent->id])->callAction('cancelContract');
    expect($sent->fresh()->status)->toBe(ContractStatus::Cancelled);

    $draft = Contract::factory()->create();
    Livewire::test(EditContract::class, ['record' => $draft->id])->callAction('deleteDraft')->assertRedirect(ListContracts::getUrl());
    expect(Contract::count())->toBe(1);
});

test('list shows contracts and filters by status', function () {
    $draft = Contract::factory()->create();
    $sent = uiSentContract();

    Livewire::test(ListContracts::class)
        ->assertCanSeeTableRecords([$draft, $sent])
        ->assertTableColumnFormattedStateSet('one_off_total', "CHF 1'440.00", $draft)
        ->assertActionHidden(TestAction::make('edit')->table($sent))
        ->filterTable('status', 'sent')
        ->assertCanSeeTableRecords([$sent])
        ->assertCanNotSeeTableRecords([$draft]);
});

<?php

use App\Domain\Documents\EstimateService;
use App\Enums\EstimateStatus;
use App\Enums\Language;
use App\Filament\Resources\Estimates\Pages\CreateEstimate;
use App\Filament\Resources\Estimates\Pages\EditEstimate;
use App\Filament\Resources\Estimates\Pages\ListEstimates;
use App\Filament\Resources\Estimates\Pages\ViewEstimate;
use App\Models\Client;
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

function uiEstimate(): Estimate
{
    return app(EstimateService::class)->createDraft(Client::factory()->create(), 'New website', Language::En)->fresh();
}

function uiSentEstimate(): Estimate
{
    $estimate = uiEstimate();
    app(EstimateService::class)->markSent($estimate, CarbonImmutable::today());

    return $estimate->fresh();
}

test('create takes an active client, title and language and opens the edit page', function () {
    $client = Client::factory()->create(['language' => Language::En]);
    $archived = Client::factory()->create(['archived_at' => now()]);

    $page = Livewire::test(CreateEstimate::class);
    expect($page->instance()->getSchema('form')->getFlatFields()['client_id']->getOptions())->toHaveKey($client->id)->not->toHaveKey($archived->id);

    $page->fillForm(['client_id' => $client->id])
        ->assertFormSet(['language' => 'en'])
        ->fillForm(['title' => 'New website'])
        ->call('create')
        ->assertHasNoFormErrors();

    $estimate = Estimate::sole();
    expect($estimate->title)->toBe('New website')->and($estimate->language)->toBe(Language::En)->and($estimate->sections)->toHaveCount(4);
    $page->assertRedirect(EditEstimate::getUrl(['record' => $estimate]));
});

test('editing stores amounts as centimes and fills them back', function () {
    $estimate = uiEstimate();

    Livewire::test(EditEstimate::class, ['record' => $estimate->id])
        ->assertFormSet(['sections.0.rate' => '120.00', 'sections.0.pricing' => 'hours'])
        ->fillForm([
            'summary' => 'Fast site',
            'show_hours' => false,
            'sections' => [
                ['title' => 'Design', 'bullets' => "Mockups\nPrototype", 'pricing' => 'hours', 'hours' => '12.5', 'rate' => '130.00'],
                ['title' => 'Goodwill', 'bullets' => null, 'pricing' => 'fixed', 'amount' => '-50.00'],
            ],
            'costs' => [['description' => 'Hosting', 'amount' => '180.00', 'frequency' => 'yearly']],
            'checklist' => [['label' => 'Hosting', 'state' => 'covered']],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $estimate->refresh();
    expect($estimate->sections)->toEqual([
        ['title' => 'Design', 'bullets' => "Mockups\nPrototype", 'pricing' => 'hours', 'hours' => '12.5', 'rate_cents' => 13000, 'amount_cents' => null],
        ['title' => 'Goodwill', 'bullets' => '', 'pricing' => 'fixed', 'hours' => null, 'rate_cents' => null, 'amount_cents' => -5000],
    ])
        ->and($estimate->costs)->toEqual([['description' => 'Hosting', 'amount_cents' => 18000, 'frequency' => 'yearly']])
        ->and($estimate->checklist)->toEqual([['label' => 'Hosting', 'state' => 'covered']])
        ->and($estimate->show_hours)->toBeFalse()
        ->and($estimate->summary)->toBe('Fast site');

    Livewire::test(EditEstimate::class, ['record' => $estimate->id])
        ->assertFormSet(['sections.0.hours' => '12.5', 'sections.0.rate' => '130.00', 'sections.1.amount' => '-50.00', 'costs.0.amount' => '180.00']);
});

test('bad numbers are refused', function (array $section, string $field) {
    Livewire::test(EditEstimate::class, ['record' => uiEstimate()->id])
        ->fillForm(['sections' => [['title' => 'Design', 'bullets' => '', ...$section]]])
        ->call('save')
        ->assertHasFormErrors(["sections.0.{$field}"]);
})->with([
    'negative hours' => [['pricing' => 'hours', 'hours' => '-2', 'rate' => '120'], 'hours'],
    'text hours' => [['pricing' => 'hours', 'hours' => 'ten', 'rate' => '120'], 'hours'],
    'bad rate' => [['pricing' => 'hours', 'hours' => '2', 'rate' => '1.234'], 'rate'],
    'bad amount' => [['pricing' => 'fixed', 'amount' => 'abc'], 'amount'],
]);

test('totals and warnings follow the unsaved form', function () {
    Livewire::test(EditEstimate::class, ['record' => uiEstimate()->id])
        ->assertSee('Not decided: Domain name')
        ->fillForm([
            'sections' => [
                ['title' => 'Design', 'bullets' => '', 'pricing' => 'hours', 'hours' => '10', 'rate' => '120'],
                ['title' => 'Launch', 'bullets' => '', 'pricing' => 'hours', 'hours' => 'oops', 'rate' => '120'],
            ],
            'costs' => [['description' => 'Hosting', 'amount' => '185.50', 'frequency' => 'yearly']],
            'checklist' => [['label' => 'SEO', 'state' => 'undecided'], ['label' => 'Domain name', 'state' => 'covered']],
        ])
        ->assertSee("CHF 1'200.00")
        ->assertSee('CHF 185.50')
        ->assertSee('No price: Launch')
        ->assertSee('Not decided: SEO')
        ->assertDontSee('Not decided: Domain name');
});

test('mark as sent lists the warnings, saves unsaved edits and sends', function () {
    $estimate = uiEstimate();

    Livewire::test(EditEstimate::class, ['record' => $estimate->id])
        ->fillForm(['title' => 'Edited title', 'checklist' => [['label' => 'Video', 'state' => 'undecided']]])
        ->mountAction('markSent')
        ->assertMountedActionModalSee(['Not decided: Video', 'No price: Design'])
        ->assertMountedActionModalDontSee('Not decided: Domain name')
        ->assertActionDataSet(['sent_on' => '2026-12-22'])
        ->callMountedAction()
        ->assertHasNoActionErrors()
        ->assertRedirect(ViewEstimate::getUrl(['record' => $estimate]));

    $estimate->refresh();
    expect($estimate->status)->toBe(EstimateStatus::Sent)
        ->and($estimate->title)->toBe('Edited title')
        ->and($estimate->checklist)->toHaveCount(1)
        ->and($estimate->pdf_path)->toBe('estimates/E-2026-001.pdf');
});

test('mark as sent stops on an invalid form or a refused rule', function () {
    $estimate = uiEstimate();

    Livewire::test(EditEstimate::class, ['record' => $estimate->id])
        ->fillForm(['title' => ''])
        ->callAction('markSent', data: ['sent_on' => '2026-12-22'])
        ->assertHasErrors(['data.title'])
        ->assertNotified('Fix the highlighted fields first')
        ->assertActionNotMounted();

    Livewire::test(EditEstimate::class, ['record' => $estimate->id])
        ->fillForm(['sections' => []])
        ->callAction('markSent', data: ['sent_on' => '2026-12-22'])
        ->assertNotified('An estimate needs at least one section.');

    expect($estimate->fresh()->status)->toBe(EstimateStatus::Draft);
});

test('actions appear only in their statuses', function () {
    $draft = uiEstimate();
    Livewire::test(ViewEstimate::class, ['record' => $draft->id])
        ->assertActionVisible('edit')->assertActionVisible('previewPdf')->assertActionVisible('markSent')->assertActionVisible('deleteDraft')->assertActionVisible('duplicate')
        ->assertActionHidden('downloadPdf')->assertActionHidden('accept')->assertActionHidden('decline');

    $sent = uiSentEstimate();
    Livewire::test(ViewEstimate::class, ['record' => $sent->id])
        ->assertActionHidden('edit')->assertActionHidden('previewPdf')->assertActionHidden('markSent')->assertActionHidden('deleteDraft')
        ->assertActionVisible('downloadPdf')->assertActionVisible('accept')->assertActionVisible('decline')->assertActionVisible('duplicate')
        ->callAction('accept', data: ['on' => '2026-12-22'])
        ->assertHasNoActionErrors();
    expect($sent->fresh()->status)->toBe(EstimateStatus::Accepted);

    Livewire::test(ViewEstimate::class, ['record' => $sent->id])->assertActionHidden('accept')->assertActionHidden('decline');
    $this->get(EditEstimate::getUrl(['record' => $sent]))->assertForbidden();
});

test('decline, duplicate and delete', function () {
    $sent = uiSentEstimate();
    Livewire::test(ViewEstimate::class, ['record' => $sent->id])->callAction('decline', data: ['on' => '2026-12-22']);
    expect($sent->fresh()->status)->toBe(EstimateStatus::Declined);

    $page = Livewire::test(ViewEstimate::class, ['record' => $sent->id])->callAction('duplicate');
    $copy = Estimate::query()->latest('id')->first();
    $page->assertRedirect(EditEstimate::getUrl(['record' => $copy]));
    expect($copy->isDraft())->toBeTrue()->and($copy->id)->not->toBe($sent->id);

    Livewire::test(EditEstimate::class, ['record' => $copy->id])->callAction('deleteDraft')->assertRedirect(ListEstimates::getUrl());
    expect(Estimate::count())->toBe(1);
});

test('the view page shows the content', function () {
    $estimate = Estimate::factory()->create();

    $this->get(ViewEstimate::getUrl(['record' => $estimate]))->assertOk()->assertSee('Maquettes')->assertSee("CHF 1'440.00");
});

test('list shows status and both totals', function () {
    $draft = Estimate::factory()->create(['costs' => [['description' => 'Hosting', 'amount_cents' => 18000, 'frequency' => 'yearly']]]);
    $sent = uiSentEstimate();

    Livewire::test(ListEstimates::class)
        ->assertCanSeeTableRecords([$draft, $sent])
        ->assertTableColumnFormattedStateSet('one_off_total', "CHF 1'440.00", $draft)
        ->assertTableColumnFormattedStateSet('yearly_total', 'CHF 180.00', $draft)
        ->assertTableColumnFormattedStateSet('status', 'Sent', $sent)
        ->assertActionHidden(TestAction::make('edit')->table($sent))
        ->filterTable('status', 'sent')
        ->assertCanSeeTableRecords([$sent])
        ->assertCanNotSeeTableRecords([$draft]);
});

test('duplicate on the edit page keeps unsaved edits', function () {
    $estimate = uiEstimate();
    Livewire::test(EditEstimate::class, ['record' => $estimate->id])->fillForm(['title' => 'Edited title'])->callAction('duplicate');

    expect($estimate->fresh()->title)->toBe('Edited title')
        ->and(Estimate::query()->latest('id')->first()->title)->toBe('Edited title')
        ->and(Estimate::count())->toBe(2);

    Livewire::test(EditEstimate::class, ['record' => $estimate->id])->fillForm(['title' => ''])->callAction('duplicate')->assertHasErrors(['data.title']);
    expect(Estimate::count())->toBe(2);
});

<?php

use App\Enums\Language;
use App\Filament\Pages\ManageDocumentSettings;
use App\Models\User;
use App\Settings\DocumentSettings;
use Filament\Forms\Components\Repeater;
use Livewire\Livewire;

use function Pest\Laravel\actingAs;

test('defaults are seeded', function () {
    $s = app(DocumentSettings::class);

    expect($s->sectionsFor(Language::En))->toBe(['Design', 'Development', 'Testing and launch', 'Project management'])
        ->and($s->checklistFor(Language::Fr))->toHaveCount(20)
        ->and($s->checklistFor(Language::Fr)[0])->toBe('Hébergement')
        ->and($s->checklistFor(Language::En)[1])->toBe('Domain name')
        ->and($s->clausesFor(Language::Fr))->toHaveCount(8)
        ->and($s->clausesFor(Language::Fr)[0])->toBe(['title' => 'Paiement', 'body' => ''])
        ->and(collect($s->clausesFor(Language::En))->pluck('body')->filter()->all())->toBe([]);
});

test('page requires an MFA-satisfied user', function () {
    actingAs(User::factory()->create())->get('/document-settings')->assertRedirect();
    actingAs(User::factory()->withMfa()->create())->get('/document-settings')->assertOk();
});

test('page saves edited, added and removed items', function () {
    actingAs(User::factory()->withMfa()->create());
    $undo = Repeater::fake();

    Livewire::test(ManageDocumentSettings::class)
        ->fillForm([
            'default_sections' => [['fr' => 'Conseil', 'en' => 'Consulting']],
            'default_checklist' => [['fr' => 'Hébergement', 'en' => 'Hosting'], ['fr' => 'Vidéo', 'en' => 'Video']],
            'default_clauses' => [['title_fr' => 'Paiement', 'title_en' => 'Payment', 'body_fr' => 'À 30 jours.', 'body_en' => null]],
        ])
        ->call('save')
        ->assertHasNoFormErrors();
    $undo();

    $s = app(DocumentSettings::class)->refresh();
    expect($s->default_sections)->toEqual([['fr' => 'Conseil', 'en' => 'Consulting']])
        ->and($s->checklistFor(Language::En))->toBe(['Hosting', 'Video'])
        ->and($s->clausesFor(Language::Fr))->toBe([['title' => 'Paiement', 'body' => 'À 30 jours.']])
        ->and($s->clausesFor(Language::En))->toBe([['title' => 'Payment', 'body' => '']]);
});

test('both languages are required for names', function () {
    actingAs(User::factory()->withMfa()->create());
    $undo = Repeater::fake();

    Livewire::test(ManageDocumentSettings::class)
        ->fillForm(['default_checklist' => [['fr' => 'Hébergement', 'en' => '']]])
        ->call('save')
        ->assertHasFormErrors(['default_checklist.0.en']);
    $undo();
});

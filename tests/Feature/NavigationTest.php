<?php

use App\Models\User;
use Filament\Facades\Filament;

use function Pest\Laravel\actingAs;

test('tasks lead the sidebar and the rest is grouped', function () {
    actingAs(User::factory()->withMfa()->create())->get('/')->assertOk()->assertSee('nav-tasks', false);

    $groups = collect(Filament::getPanel('admin')->getNavigation())
        ->mapWithKeys(fn ($group) => [(string) $group->getLabel() => collect($group->getItems())->map->getLabel()->values()->all()])
        ->all();

    expect($groups)->toBe([
        '' => ['Tasks', 'Dashboard'],
        'Work' => ['Clients', 'Projects'],
        'Billing' => ['Expenses', 'Invoices'],
        'Proposals' => ['Estimates', 'Contracts'],
        'Settings' => ['Billing', 'Documents'],
    ]);
});

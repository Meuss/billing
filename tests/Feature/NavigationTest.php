<?php

use App\Models\User;
use Filament\Facades\Filament;

use function Pest\Laravel\actingAs;

test('tasks follow the dashboard and the rest is grouped', function () {
    actingAs(User::factory()->withMfa()->create())->get('/')->assertOk();

    $groups = collect(Filament::getPanel('admin')->getNavigation())
        ->mapWithKeys(fn ($group) => [(string) $group->getLabel() => collect($group->getItems())->map->getLabel()->values()->all()])
        ->all();

    expect($groups)->toBe([
        '' => ['Dashboard', 'Tasks'],
        'Work' => ['Clients', 'Projects'],
        'Billing' => ['Expenses', 'Invoices'],
        'Proposals' => ['Estimates', 'Contracts'],
        'Settings' => ['Billing', 'Documents'],
    ]);
});

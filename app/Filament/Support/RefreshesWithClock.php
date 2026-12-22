<?php

namespace App\Filament\Support;

use Livewire\Attributes\On;

/** Re-renders the component when the clock starts or stops anywhere on the page. */
trait RefreshesWithClock
{
    #[On('clock-changed')]
    public function refreshWithClock(): void {}
}

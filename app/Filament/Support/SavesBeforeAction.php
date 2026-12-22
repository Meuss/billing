<?php

namespace App\Filament\Support;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/** For edit pages whose header actions must include the unsaved form edits. */
trait SavesBeforeAction
{
    /** Saves the form; when it is invalid, closes the action's modal and points at the marked fields instead of running it. */
    protected function saveBefore(Action $action): void
    {
        try {
            $this->save(shouldRedirect: false, shouldSendSavedNotification: false);
        } catch (ValidationException $e) {
            $this->setErrorBag($e->validator->errors());
            $this->dispatch('form-validation-error', livewireId: $this->getId());
            Notification::make()->danger()->title('Fix the highlighted fields first')->send();
            $action->cancel();
        }
    }
}

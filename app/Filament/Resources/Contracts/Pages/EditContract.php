<?php

namespace App\Filament\Resources\Contracts\Pages;

use App\Domain\Documents\ContractService;
use App\Filament\Resources\Contracts\ContractActions;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Contracts\Schemas\ContractForm;
use App\Filament\Support\SavesBeforeAction;
use App\Models\Contract;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditContract extends EditRecord
{
    use SavesBeforeAction;

    protected static string $resource = ContractResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            ContractActions::previewPdf(),
            // Sending freezes the contract: save the form first so unsaved edits are sent too.
            ContractActions::markSent(fn (): array => ContractForm::clauses($this->data['clauses'] ?? []))
                ->before(fn (Action $action) => $this->saveBefore($action)),
            ContractActions::deleteDraft(),
        ];
    }

    /** @param Contract $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            app(ContractService::class)->update($record, [...$data, 'clauses' => ContractForm::clauses($data['clauses'] ?? [])]);
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }

        return $record;
    }
}

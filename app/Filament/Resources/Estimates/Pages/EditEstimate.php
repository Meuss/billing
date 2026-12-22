<?php

namespace App\Filament\Resources\Estimates\Pages;

use App\Domain\Documents\EstimateService;
use App\Filament\Resources\Estimates\EstimateActions;
use App\Filament\Resources\Estimates\EstimateResource;
use App\Filament\Resources\Estimates\Schemas\EstimateForm;
use App\Filament\Support\SavesBeforeAction;
use App\Models\Estimate;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditEstimate extends EditRecord
{
    use SavesBeforeAction;

    protected static string $resource = EstimateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            EstimateActions::previewPdf(),
            // Sending freezes the estimate: save the form first so unsaved edits are sent too.
            EstimateActions::markSent(fn (): array => EstimateForm::fromForm($this->data))
                ->before(fn (Action $action) => $this->saveBefore($action)),
            EstimateActions::duplicate()->before(fn (Action $action) => $this->saveBefore($action)),
            EstimateActions::deleteDraft(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        return EstimateForm::toForm($data);
    }

    /** @param Estimate $record */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            app(EstimateService::class)->update($record, EstimateForm::fromForm($data));
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();
            $this->halt();
        }

        return $record;
    }
}

<?php

namespace App\Filament\Resources\Estimates\Pages;

use App\Filament\Resources\Estimates\EstimateActions;
use App\Filament\Resources\Estimates\EstimateResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewEstimate extends ViewRecord
{
    protected static string $resource = EstimateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            EstimateActions::previewPdf(),
            EstimateActions::downloadPdf(),
            EstimateActions::markSent(),
            EstimateActions::accept(),
            EstimateActions::decline(),
            EstimateActions::createContract(),
            EstimateActions::viewContract(),
            EstimateActions::duplicate(),
            EstimateActions::deleteDraft(),
        ];
    }
}

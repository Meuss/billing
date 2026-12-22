<?php

namespace App\Filament\Resources\Contracts\Pages;

use App\Filament\Resources\Contracts\ContractActions;
use App\Filament\Resources\Contracts\ContractResource;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewContract extends ViewRecord
{
    protected static string $resource = ContractResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            ContractActions::previewPdf(),
            ContractActions::downloadPdf(),
            ContractActions::markSent(),
            ContractActions::markSigned(),
            ContractActions::cancel(),
            ContractActions::deleteDraft(),
        ];
    }
}

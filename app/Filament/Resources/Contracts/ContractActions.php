<?php

namespace App\Filament\Resources\Contracts;

use App\Domain\Documents\ContractService;
use App\Domain\Documents\ContractWarnings;
use App\Enums\ContractStatus;
use App\Filament\Support\Lifecycle;
use App\Models\Contract;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;

/** Header actions for the Contract lifecycle; each shows only in the statuses where it applies. */
class ContractActions
{
    public static function previewPdf(): Action
    {
        return Action::make('previewPdf')
            ->label('Preview PDF')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->visible(fn (Contract $record): bool => $record->isDraft())
            ->url(fn (Contract $record): string => route('contracts.pdf', $record), shouldOpenInNewTab: true);
    }

    public static function downloadPdf(): Action
    {
        return Action::make('downloadPdf')
            ->label('Download PDF')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(fn (Contract $record): bool => ! $record->isDraft() && $record->pdf_path !== null)
            ->url(fn (Contract $record): string => route('contracts.pdf', $record), shouldOpenInNewTab: true);
    }

    /** @param  (Closure(): list<array{title: string, body: string}>)|null  $clauses  the edit form's unsaved clauses, for the reminders */
    public static function markSent(?Closure $clauses = null): Action
    {
        return Action::make('markSent')
            ->label('Mark as sent')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn (Contract $record): bool => $record->isDraft())
            ->modalDescription(fn (Contract $record) => Lifecycle::sendDescription(
                'Assigns the number, freezes the contract and stores its PDF.',
                ContractWarnings::for($clauses ? $clauses() : $record->clauses),
            ))
            ->schema([
                DatePicker::make('sent_on')->label('Sent date')->default(fn () => today())->maxDate(fn () => today())->required(),
            ])
            ->action(fn (Contract $record, array $data) => static::run(
                fn (ContractService $contracts) => $contracts->markSent($record, CarbonImmutable::parse($data['sent_on'])),
                'Contract sent',
                $record,
            ));
    }

    public static function markSigned(): Action
    {
        return Action::make('markSigned')
            ->label('Mark as signed')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->visible(fn (Contract $record): bool => $record->status === ContractStatus::Sent)
            ->schema([
                DatePicker::make('on')->label('Date')->default(fn () => today())->maxDate(fn () => today())->required(),
            ])
            ->action(fn (Contract $record, array $data) => static::run(
                fn (ContractService $contracts) => $contracts->markSigned($record, CarbonImmutable::parse($data['on'])),
                'Contract signed',
                $record,
            ));
    }

    public static function cancel(): Action
    {
        return Action::make('cancelContract')
            ->label('Cancel contract')
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->visible(fn (Contract $record): bool => $record->status === ContractStatus::Sent)
            ->requiresConfirmation()
            ->modalDescription('The number and PDF are kept. To start over, duplicate the estimate.')
            ->modalSubmitActionLabel('Cancel contract')
            ->action(fn (Contract $record) => static::run(
                fn (ContractService $contracts) => $contracts->cancel($record, CarbonImmutable::today()),
                'Contract cancelled',
                $record,
            ));
    }

    public static function deleteDraft(): Action
    {
        return Action::make('deleteDraft')
            ->label('Delete draft')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (Contract $record): bool => $record->isDraft())
            ->requiresConfirmation()
            ->modalDescription('The estimate can then create a new contract.')
            ->action(fn (Contract $record) => Lifecycle::run(
                fn () => app(ContractService::class)->deleteDraft($record),
                'Draft deleted',
                fn (): string => ContractResource::getUrl('index'),
            ));
    }

    private static function run(Closure $change, string $done, Contract $record): mixed
    {
        return Lifecycle::run(
            fn () => $change(app(ContractService::class)),
            $done,
            fn (): string => ContractResource::getUrl('view', ['record' => $record]),
        );
    }
}

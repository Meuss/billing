<?php

namespace App\Filament\Resources\Estimates;

use App\Domain\Documents\ContractService;
use App\Domain\Documents\EstimateService;
use App\Enums\EstimateStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Estimates\Schemas\EstimateForm;
use App\Filament\Support\Lifecycle;
use App\Models\Contract;
use App\Models\Estimate;
use Carbon\CarbonImmutable;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Support\Icons\Heroicon;

/** Header actions for the Estimate lifecycle; each shows only in the statuses where it applies. */
class EstimateActions
{
    public static function previewPdf(): Action
    {
        return Action::make('previewPdf')
            ->label('Preview PDF')
            ->icon(Heroicon::OutlinedEye)
            ->color('gray')
            ->visible(fn (Estimate $record): bool => $record->isDraft())
            ->url(fn (Estimate $record): string => route('estimates.pdf', $record), shouldOpenInNewTab: true);
    }

    public static function downloadPdf(): Action
    {
        return Action::make('downloadPdf')
            ->label('Download PDF')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->visible(fn (Estimate $record): bool => ! $record->isDraft() && $record->pdf_path !== null)
            ->url(fn (Estimate $record): string => route('estimates.pdf', $record), shouldOpenInNewTab: true);
    }

    /** @param  (Closure(): array<string, mixed>)|null  $content  the edit form's unsaved content, for the reminders */
    public static function markSent(?Closure $content = null): Action
    {
        return Action::make('markSent')
            ->label('Mark as sent')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn (Estimate $record): bool => $record->isDraft())
            ->modalDescription(fn (Estimate $record) => Lifecycle::sendDescription(
                'Assigns the number, freezes the estimate and stores its PDF.',
                EstimateForm::warnings($content ? $content() : $record->only(['sections', 'checklist'])),
            ))
            ->schema([
                DatePicker::make('sent_on')->label('Sent date')->default(fn () => today())->maxDate(fn () => today())->required(),
            ])
            ->action(fn (Estimate $record, array $data) => static::run(
                fn (EstimateService $estimates) => $estimates->markSent($record, CarbonImmutable::parse($data['sent_on'])),
                'Estimate sent',
                $record,
            ));
    }

    public static function accept(): Action
    {
        return static::decision('accept', 'Mark as accepted', 'Estimate accepted')->icon(Heroicon::OutlinedCheckCircle);
    }

    public static function decline(): Action
    {
        return static::decision('decline', 'Mark as declined', 'Estimate declined')->icon(Heroicon::OutlinedXCircle)->color('danger');
    }

    public static function createContract(): Action
    {
        return Action::make('createContract')
            ->label('Create contract')
            ->icon(Heroicon::OutlinedDocumentCheck)
            ->visible(fn (Estimate $record): bool => $record->status === EstimateStatus::Accepted && ! $record->contract()->exists())
            ->action(fn (Estimate $record) => Lifecycle::run(
                fn (): Contract => app(ContractService::class)->createFromEstimate($record),
                'Contract created',
                fn (Contract $contract): string => ContractResource::getUrl('edit', ['record' => $contract]),
            ));
    }

    public static function viewContract(): Action
    {
        return Action::make('viewContract')
            ->label('View contract')
            ->icon(Heroicon::OutlinedDocumentCheck)
            ->color('gray')
            ->visible(fn (Estimate $record): bool => $record->contract()->exists())
            ->url(fn (Estimate $record): string => ContractResource::getUrl('view', ['record' => $record->contract]));
    }

    public static function duplicate(): Action
    {
        return Action::make('duplicate')
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->color('gray')
            ->action(fn (Estimate $record) => Lifecycle::run(
                fn (): Estimate => app(EstimateService::class)->duplicate($record),
                'Estimate duplicated',
                fn (Estimate $copy): string => EstimateResource::getUrl('edit', ['record' => $copy]),
            ));
    }

    public static function deleteDraft(): Action
    {
        return Action::make('deleteDraft')
            ->label('Delete draft')
            ->icon(Heroicon::OutlinedTrash)
            ->color('danger')
            ->visible(fn (Estimate $record): bool => $record->isDraft())
            ->requiresConfirmation()
            ->action(fn (Estimate $record) => Lifecycle::run(
                fn () => app(EstimateService::class)->deleteDraft($record),
                'Draft deleted',
                fn (): string => EstimateResource::getUrl('index'),
            ));
    }

    private static function decision(string $name, string $label, string $done): Action
    {
        return Action::make($name)
            ->label($label)
            ->visible(fn (Estimate $record): bool => $record->status === EstimateStatus::Sent)
            ->schema([
                DatePicker::make('on')->label('Date')->default(fn () => today())->maxDate(fn () => today())->required(),
            ])
            ->action(fn (Estimate $record, array $data) => static::run(
                fn (EstimateService $estimates) => $estimates->{$name}($record, CarbonImmutable::parse($data['on'])),
                $done,
                $record,
            ));
    }

    private static function run(Closure $change, string $done, Estimate $record): mixed
    {
        return Lifecycle::run(
            fn () => $change(app(EstimateService::class)),
            $done,
            fn (): string => EstimateResource::getUrl('view', ['record' => $record]),
        );
    }
}

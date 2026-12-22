<?php

namespace App\Filament\Resources\Estimates\Pages;

use App\Domain\Documents\EstimateService;
use App\Enums\Language;
use App\Filament\Resources\Estimates\EstimateResource;
use App\Models\Client;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;

/** A new Estimate starts from the default sections and checklist in the chosen language. */
class CreateEstimate extends CreateRecord
{
    protected static string $resource = EstimateResource::class;

    protected static bool $canCreateAnother = false;

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Select::make('client_id')
                ->label('Client')
                ->options(fn (): array => Client::query()->active()->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->required()
                ->live()
                ->afterStateUpdated(fn (mixed $state, Set $set) => $set('language', Client::find($state)?->language->value)),
            TextInput::make('title')->placeholder('e.g. Website redesign')->required()->maxLength(255),
            Select::make('language')
                ->options(collect(Language::cases())->mapWithKeys(fn (Language $language): array => [$language->value => $language->label()])->all())
                ->helperText('Cannot be changed later: the starting texts depend on it.')
                ->required(),
        ]);
    }

    protected function handleRecordCreation(array $data): Model
    {
        return app(EstimateService::class)->createDraft(
            Client::query()->active()->findOrFail($data['client_id']),
            $data['title'],
            Language::from($data['language']),
        );
    }

    protected function getRedirectUrl(): string
    {
        return EstimateResource::getUrl('edit', ['record' => $this->getRecord()]);
    }
}

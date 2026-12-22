<?php

namespace App\Filament\Pages;

use App\Settings\DocumentSettings;
use BackedEnum;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

class ManageDocumentSettings extends SettingsPage
{
    protected static string $settings = DocumentSettings::class;

    protected static ?string $navigationLabel = 'Document settings';

    protected static ?string $title = 'Document settings';

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentList;

    protected static ?string $slug = 'document-settings';

    public function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Estimate sections')
                ->description('Every new estimate starts with these. Changes affect new documents only.')
                ->collapsible()
                ->schema([static::names('default_sections', 'Add section')]),
            Section::make('Checklist')
                ->description('What to think about in every new estimate.')
                ->collapsible()
                ->schema([static::names('default_checklist', 'Add item')]),
            Section::make('Contract clauses')
                ->description('Use your own wording. Clauses without text are left out of the PDF.')
                ->collapsible()
                ->schema([
                    Repeater::make('default_clauses')
                        ->hiddenLabel()
                        ->addActionLabel('Add clause')
                        ->itemLabel(fn (array $state): ?string => $state['title_en'] ?? null)
                        ->collapsible()
                        ->columns(2)
                        ->schema([
                            TextInput::make('title_fr')->label('Title (French)')->required()->maxLength(255),
                            TextInput::make('title_en')->label('Title (English)')->required()->maxLength(255),
                            Textarea::make('body_fr')->label('Text (French)')->rows(4),
                            Textarea::make('body_en')->label('Text (English)')->rows(4),
                        ]),
                ]),
        ]);
    }

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $data['default_sections'] = array_values($data['default_sections'] ?? []);
        $data['default_checklist'] = array_values($data['default_checklist'] ?? []);
        $data['default_clauses'] = array_map(fn (array $clause): array => [
            ...$clause,
            'body_fr' => (string) ($clause['body_fr'] ?? ''),
            'body_en' => (string) ($clause['body_en'] ?? ''),
        ], array_values($data['default_clauses'] ?? []));

        return $data;
    }

    private static function names(string $field, string $addLabel): Repeater
    {
        return Repeater::make($field)
            ->hiddenLabel()
            ->addActionLabel($addLabel)
            ->columns(2)
            ->schema([
                TextInput::make('fr')->label('French')->required()->maxLength(255),
                TextInput::make('en')->label('English')->required()->maxLength(255),
            ]);
    }
}

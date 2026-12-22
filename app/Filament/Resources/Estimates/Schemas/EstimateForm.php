<?php

namespace App\Filament\Resources\Estimates\Schemas;

use App\Domain\Documents\DocumentTotals;
use App\Domain\Documents\EstimateWarnings;
use App\Enums\ChecklistState;
use App\Enums\CostFrequency;
use App\Enums\SectionPricing;
use App\Filament\Support\Lifecycle;
use App\Models\Estimate;
use App\Settings\BillingSettings;
use App\Support\Chf;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/** The draft edit form, with totals and reminders that follow the unsaved state. */
class EstimateForm
{
    private const POSITIVE = '/^\d{1,7}(\.\d{1,2})?$/';

    private const SIGNED = '/^-?\d{1,7}(\.\d{1,2})?$/';

    private const MESSAGE = 'Enter a number with at most two decimals, e.g. 120.00.';

    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make('Estimate')->columns(2)->schema([
                TextEntry::make('client_name')->label('Client')->state(fn (Estimate $record): string => $record->client->name),
                TextEntry::make('pdf_language')->label('PDF language')->state(fn (Estimate $record): string => $record->language->label()),
                TextInput::make('title')->required()->maxLength(255),
                DatePicker::make('valid_until')->label('Valid until')->helperText('Blank: 30 days after the sent date.'),
                Textarea::make('summary')->helperText('Two or three sentences.')->rows(3)->columnSpanFull(),
                Toggle::make('show_hours')->label('Show hours and rates on the PDF')->live(),
            ]),
            Section::make('Work')->schema([static::sections()]),
            Section::make('Costs')->description('Hosting, domain, licences and other things to pay for.')->schema([static::costs()]),
            Section::make('Checklist')
                ->description('Covered: already in Work or Costs. Not included: printed on the PDF.')
                ->collapsible()
                ->schema([static::checklist()]),
            Section::make('Totals')->columns(3)->schema([
                TextEntry::make('totals_one_off')->label('One-off total')->weight('bold')
                    ->state(fn (Get $get): string => Chf::format(static::totals($get)->oneOffCents)),
                TextEntry::make('totals_yearly')->label('Yearly total')
                    ->state(fn (Get $get): string => Chf::format(static::totals($get)->yearlyCents)),
                TextEntry::make('warnings')->label('Still open')->color('warning')->placeholder('Nothing')
                    ->state(fn (Get $get): ?Htmlable => ($warnings = static::warnings(static::content($get))) === [] ? null : Lifecycle::lines($warnings)),
            ]),
        ]);
    }

    /** Stored values → form: centimes become CHF text. */
    public static function toForm(array $data): array
    {
        $chf = fn (?int $cents): ?string => $cents === null ? null : Chf::fromCents($cents);
        $data['sections'] = array_map(fn (array $section): array => [
            'title' => $section['title'],
            'bullets' => $section['bullets'],
            'pricing' => $section['pricing'],
            'hours' => $section['hours'],
            'rate' => $chf($section['rate_cents']) ?? static::defaultRate(),
            'amount' => $chf($section['amount_cents']),
        ], $data['sections'] ?? []);
        $data['costs'] = array_map(fn (array $cost): array => [
            'description' => $cost['description'],
            'amount' => $chf($cost['amount_cents']),
            'frequency' => $cost['frequency'],
        ], $data['costs'] ?? []);

        return $data;
    }

    /** Form → stored values. Also reads the unsaved state, so an unparseable number counts as no price. */
    public static function fromForm(array $data): array
    {
        $cents = fn (mixed $value, string $pattern): ?int => static::matches($pattern, $value) ? Chf::toCents((string) $value) : null;

        $data['sections'] = array_map(function (array $section) use ($cents): array {
            $byHours = ($section['pricing'] ?? null) !== SectionPricing::Fixed->value;
            $hours = $section['hours'] ?? null;

            return [
                'title' => (string) ($section['title'] ?? ''),
                'bullets' => (string) ($section['bullets'] ?? ''),
                'pricing' => ($byHours ? SectionPricing::Hours : SectionPricing::Fixed)->value,
                'hours' => $byHours && static::matches(self::POSITIVE, $hours) ? trim((string) $hours) : null,
                'rate_cents' => $byHours ? $cents($section['rate'] ?? null, self::POSITIVE) : null,
                'amount_cents' => $byHours ? null : $cents($section['amount'] ?? null, self::SIGNED),
            ];
        }, array_values($data['sections'] ?? []));

        $data['costs'] = array_map(fn (array $cost): array => [
            'description' => (string) ($cost['description'] ?? ''),
            'amount_cents' => $cents($cost['amount'] ?? null, self::POSITIVE) ?? 0,
            'frequency' => $cost['frequency'] ?? CostFrequency::Yearly->value,
        ], array_values($data['costs'] ?? []));

        $data['checklist'] = array_map(fn (array $item): array => [
            'label' => (string) ($item['label'] ?? ''),
            'state' => $item['state'] ?? ChecklistState::Undecided->value,
        ], array_values($data['checklist'] ?? []));

        return $data;
    }

    /**
     * @param  array<string, mixed>  $content  as returned by fromForm()
     * @return list<string>
     */
    public static function warnings(array $content): array
    {
        return EstimateWarnings::for($content['sections'], $content['checklist']);
    }

    private static function sections(): Repeater
    {
        $byHours = fn (Get $get): bool => $get('pricing') !== SectionPricing::Fixed->value;

        return Repeater::make('sections')
            ->hiddenLabel()
            ->addActionLabel('Add section')
            ->defaultItems(0)
            ->collapsible()
            ->itemLabel(fn (array $state): ?string => $state['title'] ?? null)
            ->columns(3)
            ->schema([
                TextInput::make('title')->required()->maxLength(255)->live(onBlur: true)->columnSpanFull(),
                Textarea::make('bullets')->label('Bullet points')->helperText('One per line.')->rows(3)->columnSpanFull(),
                Select::make('pricing')->label('Price')
                    ->options(static::options(SectionPricing::cases()))
                    ->default(SectionPricing::Hours->value)->selectablePlaceholder(false)->required()->live(),
                TextInput::make('hours')->suffix('h')->live(onBlur: true)
                    ->rule('regex:'.self::POSITIVE)->validationMessages(['regex' => self::MESSAGE])
                    ->visible($byHours),
                TextInput::make('rate')->label('Hourly rate')->prefix('CHF')->live(onBlur: true)
                    ->default(fn (): string => static::defaultRate())
                    ->required()->rule('regex:'.self::POSITIVE)->validationMessages(['regex' => self::MESSAGE])
                    ->visible($byHours),
                TextInput::make('amount')->prefix('CHF')->live(onBlur: true)
                    ->helperText('Can be negative, for a reduction.')
                    ->rule('regex:'.self::SIGNED)->validationMessages(['regex' => self::MESSAGE])
                    ->hidden($byHours),
            ]);
    }

    private static function costs(): Repeater
    {
        return Repeater::make('costs')
            ->hiddenLabel()
            ->addActionLabel('Add cost')
            ->defaultItems(0)
            ->table([
                TableColumn::make('Description'),
                TableColumn::make('Amount')->width('12rem'),
                TableColumn::make('Paid')->width('12rem'),
            ])
            ->schema([
                TextInput::make('description')->required()->maxLength(255),
                TextInput::make('amount')->prefix('CHF')->live(onBlur: true)
                    ->required()->rule('regex:'.self::POSITIVE)->validationMessages(['regex' => self::MESSAGE]),
                Select::make('frequency')->options(static::options(CostFrequency::cases()))
                    ->default(CostFrequency::Yearly->value)->selectablePlaceholder(false)->required()->live(),
            ]);
    }

    private static function checklist(): Repeater
    {
        return Repeater::make('checklist')
            ->hiddenLabel()
            ->addActionLabel('Add item')
            ->defaultItems(0)
            ->reorderable(false)
            ->table([
                TableColumn::make('Item'),
                TableColumn::make('Decision')->width('30rem'),
            ])
            ->schema([
                TextInput::make('label')->required()->maxLength(255)->live(onBlur: true),
                ToggleButtons::make('state')->grouped()
                    ->options(static::options(ChecklistState::cases()))
                    ->colors(collect(ChecklistState::cases())->mapWithKeys(fn (ChecklistState $state): array => [$state->value => $state->color()])->all())
                    ->default(ChecklistState::Undecided->value)->required()->live(),
            ]);
    }

    /** @return array<string, mixed> */
    private static function content(Get $get): array
    {
        return static::fromForm(['sections' => $get('sections'), 'costs' => $get('costs'), 'checklist' => $get('checklist')]);
    }

    private static function totals(Get $get): DocumentTotals
    {
        $content = static::content($get);

        return DocumentTotals::for($content['sections'], $content['costs']);
    }

    private static function matches(string $pattern, mixed $value): bool
    {
        return is_scalar($value) && preg_match($pattern, trim((string) $value)) === 1;
    }

    private static function defaultRate(): string
    {
        return Chf::fromCents(app(BillingSettings::class)->default_rate_cents);
    }

    /** @return array<string, string> */
    private static function options(array $cases): array
    {
        return collect($cases)->mapWithKeys(fn ($case): array => [$case->value => $case->label()])->all();
    }
}

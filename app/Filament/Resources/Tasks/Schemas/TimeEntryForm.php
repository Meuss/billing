<?php

namespace App\Filament\Resources\Tasks\Schemas;

use App\Domain\Time\Duration;
use App\Models\RunningClock;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TimePicker;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

/** The Time Entry form, used by the Task's table and by the clock's Stop button. */
class TimeEntryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('duration')
                ->label('Duration')
                ->options(fn (Get $get): array => self::durationOptions((int) $get('duration')))
                ->searchable()
                ->required()
                ->live()
                ->afterStateUpdated(function (Get $get, Set $set): void {
                    if (blank($get('duration'))) {
                        return;
                    }

                    $end = self::combine($get('ended_on') ?: $get('started_on'), $get('ended_time'))
                        ?? Duration::floorToFiveMinutes(CarbonImmutable::now());

                    self::fillTimes($set, $end->subMinutes((int) $get('duration')), $end);
                })
                ->columnSpanFull(),
            DatePicker::make('started_on')->label('Start date')->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => self::startChanged($get, $set)),
            TimePicker::make('started_time')->label('Start time')->seconds(false)->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => self::startChanged($get, $set)),
            DatePicker::make('ended_on')->label('End date')->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => self::endChanged($get, $set)),
            TimePicker::make('ended_time')->label('End time')->seconds(false)->live()
                ->afterStateUpdated(fn (Get $get, Set $set) => self::endChanged($get, $set))
                ->rule(fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get): void {
                    $start = self::combine($get('started_on'), $get('started_time'));
                    $end = self::combine($get('ended_on') ?: $get('started_on'), $value);

                    if ($start && $end && $end->lessThanOrEqualTo($start)) {
                        $fail('The end must be after the start.');
                    }
                }),
            Textarea::make('description')->columnSpanFull(),
        ]);
    }

    /** @return array<string, mixed> */
    public static function state(TimeEntry $entry): array
    {
        return [
            'started_on' => $entry->started_at->toDateString(),
            'started_time' => $entry->started_at->format('H:i'),
            'ended_on' => $entry->ended_at->toDateString(),
            'ended_time' => $entry->ended_at->format('H:i'),
            'duration' => $entry->duration_minutes,
            'description' => $entry->description,
        ];
    }

    /** The worked time up to now, under the usual rounding. @return array<string, mixed> */
    public static function stateForClock(RunningClock $clock): array
    {
        $start = Duration::floorToFiveMinutes($clock->started_at);
        $minutes = Duration::roundUp((int) ceil($clock->elapsedSeconds() / 60));

        return self::state((new TimeEntry)->forceFill([
            'started_at' => $start,
            'ended_at' => $start->addMinutes($minutes),
            'duration_minutes' => $minutes,
        ]));
    }

    /** An unsaved entry, without its Task. @param array<string, mixed> $data */
    public static function build(array $data): TimeEntry
    {
        $minutes = (int) $data['duration'];
        $description = filled($data['description'] ?? null) ? $data['description'] : null;
        $start = self::combine($data['started_on'] ?? null, $data['started_time'] ?? null);

        if (! $start) {
            // Nothing entered: the entry ends now (floored to 5 minutes, never in the future) and starts a duration earlier.
            $end = self::combine(($data['ended_on'] ?? null) ?: ($data['started_on'] ?? null), $data['ended_time'] ?? null)
                ?? Duration::floorToFiveMinutes(CarbonImmutable::now());
            $start = $end->subMinutes($minutes);
        }

        return (new TimeEntry)->forceFill([
            'started_at' => $start,
            'duration_minutes' => $minutes,
            'description' => $description,
        ]);
    }

    /** Start edited: floor it to 5 minutes and let the end follow (duration stays). */
    protected static function startChanged(Get $get, Set $set): void
    {
        $start = self::combine($get('started_on'), $get('started_time'));

        if (! $start) {
            return;
        }

        $start = Duration::floorToFiveMinutes($start);
        $set('started_on', $start->toDateString());
        $set('started_time', $start->format('H:i'));

        if (filled($get('duration'))) {
            $end = $start->addMinutes((int) $get('duration'));
            $set('ended_on', $end->toDateString());
            $set('ended_time', $end->format('H:i'));
        }
    }

    /** End edited: floor it, recompute the duration (rounded up to 15 minutes), then the end follows. */
    protected static function endChanged(Get $get, Set $set): void
    {
        $end = self::combine($get('ended_on') ?: $get('started_on'), $get('ended_time'));

        if (! $end) {
            return;
        }

        $end = Duration::floorToFiveMinutes($end);
        $start = self::combine($get('started_on'), $get('started_time'));

        if ($start && $end->greaterThan($start)) {
            $minutes = Duration::roundUp((int) ceil($start->diffInSeconds($end) / 60));
            $set('duration', $minutes);
            $end = $start->addMinutes($minutes);
        }

        $set('ended_on', $end->toDateString());
        $set('ended_time', $end->format('H:i'));
    }

    protected static function fillTimes(Set $set, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $set('started_on', $start->toDateString());
        $set('started_time', $start->format('H:i'));
        $set('ended_on', $end->toDateString());
        $set('ended_time', $end->format('H:i'));
    }

    protected static function combine(mixed $date, mixed $time): ?CarbonImmutable
    {
        if (blank($date) || blank($time)) {
            return null;
        }

        return CarbonImmutable::parse(CarbonImmutable::parse($date)->toDateString().' '.CarbonImmutable::parse($time)->format('H:i'));
    }

    /**
     * @return array<int, string> minutes => HH:MM, in 15-minute steps up to 12:00 (plus the current value if outside)
     */
    protected static function durationOptions(int $current = 0): array
    {
        $minutes = range(Duration::STEP_MINUTES, 720, Duration::STEP_MINUTES);

        if ($current > 0 && ! in_array($current, $minutes, true)) {
            $minutes[] = $current;
            sort($minutes);
        }

        return collect($minutes)
            ->mapWithKeys(fn (int $m) => [$m => sprintf('%02d:%02d', intdiv($m, 60), $m % 60)])
            ->all();
    }
}

<?php

namespace App\Filament\Support;

use Closure;
use DomainException;
use Filament\Notifications\Notification;
use Illuminate\Support\HtmlString;

/** Shared by the Estimate and Contract header actions. */
class Lifecycle
{
    /**
     * Runs a change; a refused one becomes a danger notification, a done one opens the page $url returns.
     *
     * @param  Closure(): mixed  $change  its result is passed to $url
     * @param  Closure(mixed): string  $url
     */
    public static function run(Closure $change, string $done, Closure $url): mixed
    {
        try {
            $result = $change();
        } catch (DomainException $e) {
            Notification::make()->danger()->title($e->getMessage())->send();

            return null;
        }
        Notification::make()->success()->title($done)->send();

        return redirect($url($result));
    }

    /**
     * The text of a "Mark as sent" modal, with reminders of what may have been forgotten.
     *
     * @param  list<string>  $warnings
     */
    public static function sendDescription(string $intro, array $warnings): HtmlString
    {
        if ($warnings === []) {
            return new HtmlString(e($intro));
        }

        return new HtmlString(e($intro).'<br><br><strong>Check before sending:</strong><br>'.static::lines($warnings));
    }

    /** @param  list<string>  $lines */
    public static function lines(array $lines): HtmlString
    {
        return new HtmlString(implode('<br>', array_map(e(...), $lines)));
    }
}

<?php

namespace App\Filament\Widgets;

use App\Domain\Reporting\UnbilledWork;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Support\Chf;
use App\Support\Hours;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** The headline amounts at the top of the dashboard; the tables below give the detail. */
class KeyFigures extends StatsOverviewWidget
{
    protected static ?int $sort = 1;

    protected function getStats(): array
    {
        return [
            $this->unbilledWork(),
            $this->openInvoices(),
            Stat::make('Revenue paid in '.today()->year, Chf::format(self::paidThisYearCents())),
        ];
    }

    protected function unbilledWork(): Stat
    {
        $rows = UnbilledWork::perClient();

        return Stat::make('Unbilled work', Chf::format((int) $rows->sum('total_cents')))
            ->description(Hours::format((int) $rows->sum('minutes')).' h, plus expenses');
    }

    protected function openInvoices(): Stat
    {
        $count = Invoice::query()->open()->count();
        $overdue = Invoice::query()->overdue()->count();

        return Stat::make('Open invoices', Chf::format((int) Invoice::query()->open()->sum('total_cents')))
            ->description($count.' '.($count === 1 ? 'invoice' : 'invoices').($overdue > 0 ? ", {$overdue} overdue" : ''))
            ->descriptionColor($overdue > 0 ? 'danger' : 'gray');
    }

    public static function paidThisYearCents(): int
    {
        return (int) Invoice::query()
            ->where('status', InvoiceStatus::Paid)
            ->whereBetween('paid_on', [today()->startOfYear(), today()->endOfYear()])
            ->sum('total_cents');
    }
}

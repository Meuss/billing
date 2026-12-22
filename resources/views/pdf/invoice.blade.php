@php
    use App\Support\Chf;
    use App\Support\Hours;

    $t = fn (string $key): string => __("invoice.$key", [], $locale);
    $date = fn ($value): string => $value ? $value->format('d.m.Y') : '—';
    $quantity = fn (string $value): string => str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<title>{{ $t('title') }} {{ $invoice->number }}</title>
<style>
    @include('pdf.partials.styles')

    .supplier { font-size: 8pt; color: #6b6b67; }
    .entries { margin: 1pt 0 0 0; }
    .entries td { font-size: 8pt; line-height: 1.25; padding: 1pt 0; }
    .entries td.e-date { width: 52pt; font-family: 'DM Mono'; font-size: 7.5pt; color: #6b6b67; padding-top: 2pt; }
    .entries td.e-duration { width: 30pt; font-family: 'DM Mono'; font-size: 7.5pt; color: #6b6b67; padding-top: 2pt; }
</style>
</head>
<body>
@if ($draft)
    <div class="watermark">{{ $t('watermark') }}</div>
@endif

@include('pdf.partials.footer', ['showIban' => true])

@include('pdf.partials.header')

<table class="intro">
    <tr>
        <td style="width: 58%;">
            <div class="label" style="margin-bottom: 5pt;">{{ $t('bill_to') }}</div>
            @include('pdf.partials.client')
        </td>
        <td>
            <table class="meta">
                <tr><td class="label">{{ $t('number') }}</td><td class="mono">{{ $invoice->number ?? '—' }}</td></tr>
                <tr><td class="label">{{ $t('sent_on') }}</td><td class="mono">{{ $date($invoice->sent_on) }}</td></tr>
                <tr><td class="label">{{ $t('due_on') }}</td><td class="mono">{{ $date($invoice->due_on) }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<h1>{{ $t('title') }}@if ($invoice->number) {{ $invoice->number }}@endif @if ($draft)&nbsp;<span class="status">{{ $t('draft') }}</span>@endif</h1>
@if (filled($invoice->note))
    <div class="note">{{ $invoice->note }}</div>
@endif

<table class="lines">
    @foreach ($projectGroups as $group)
        <tr class="section {{ $loop->first ? 'first-section' : '' }}">
            <td class="title">{{ $group['name'] }}</td>
            <td class="label num col-qty">{{ $t('hours') }}</td>
            <td class="label num col-unit">{{ $t('rate') }}</td>
            <td class="label num col-amount">{{ $t('amount') }}</td>
        </tr>
        @foreach ($group['lines'] as $line)
            <tr class="line">
                <td class="strong">{{ $line->description }}</td>
                <td class="mono num">{{ Hours::format($line->billableMinutes()) }}</td>
                <td class="mono num">{{ Chf::format($line->unit_price_cents) }}{{ $t('per_hour') }}</td>
                <td class="mono num">{{ Chf::format($line->amountCents()) }}</td>
            </tr>
            <tr>
                <td class="end" colspan="4">
                    @if ($line->task->timeEntries->isNotEmpty())
                        <table class="entries">
                            @foreach ($line->task->timeEntries as $entry)
                                <tr>
                                    <td class="e-date">{{ $entry->started_at->format('d.m.Y') }}</td>
                                    <td class="e-duration">{{ Hours::format($entry->duration_minutes) }}</td>
                                    <td>{{ $entry->description }}</td>
                                </tr>
                            @endforeach
                        </table>
                    @endif
                </td>
            </tr>
        @endforeach
    @endforeach

    @if ($expenseLines->isNotEmpty())
        <tr class="section {{ $projectGroups->isEmpty() ? 'first-section' : '' }}">
            <td class="title" colspan="3">{{ $t('expenses') }}</td>
            <td class="label num col-amount">{{ $t('amount') }}</td>
        </tr>
        @foreach ($expenseLines as $line)
            <tr class="line">
                <td class="end" colspan="3">
                    {{ $line->description }}
                    @if ($line->expense)
                        <span class="supplier">&nbsp;·&nbsp;{{ $line->expense->supplier }}@if (filled($line->expense->original_amount_note)) ({{ $line->expense->original_amount_note }})@endif</span>
                    @endif
                </td>
                <td class="mono num end">{{ Chf::format($line->amountCents()) }}</td>
            </tr>
        @endforeach
    @endif

    @if ($itemLines->isNotEmpty())
        <tr class="section {{ $projectGroups->isEmpty() && $expenseLines->isEmpty() ? 'first-section' : '' }}">
            <td class="title">{{ $t('items') }}</td>
            <td class="label num col-qty">{{ $t('quantity') }}</td>
            <td class="label num col-unit">{{ $t('unit_price') }}</td>
            <td class="label num col-amount">{{ $t('amount') }}</td>
        </tr>
        @foreach ($itemLines as $line)
            <tr class="line">
                <td class="end">{{ $line->description }}</td>
                <td class="mono num end">{{ $quantity((string) $line->quantity) }}</td>
                <td class="mono num end">{{ Chf::format($line->unit_price_cents) }}</td>
                <td class="mono num end">{{ Chf::format($line->amountCents()) }}</td>
            </tr>
        @endforeach
    @endif
</table>

<table class="totals">
    <tr>
        <td class="spacer"></td>
        <td class="label">{{ $t('subtotal') }}</td>
        <td class="mono num">{{ Chf::format($totals->subtotalCents) }}</td>
    </tr>
    @if ($totals->discountCents !== 0)
        <tr>
            <td class="spacer"></td>
            <td class="label">{{ $discountLabel }}</td>
            <td class="mono num">{{ Chf::format(-$totals->discountCents) }}</td>
        </tr>
    @endif
    @if ($totals->roundingCents !== 0)
        <tr>
            <td class="spacer"></td>
            <td class="label">{{ $t('rounding') }}</td>
            <td class="mono num">{{ Chf::format($totals->roundingCents) }}</td>
        </tr>
    @endif
    <tr class="total">
        <td class="spacer"></td>
        <td class="word">{{ $t('total') }}</td>
        <td class="amount num">{{ Chf::format($totals->totalCents) }}</td>
    </tr>
</table>
</body>
</html>

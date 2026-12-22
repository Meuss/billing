@php
    $t = fn (string $key): string => __("document.$key", [], $locale);
    $clauses = array_values(array_filter($document->clauses, fn (array $clause): bool => filled($clause['body'])));
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<title>{{ $t('contract') }} {{ $document->number }}</title>
<style>
    @include('pdf.partials.styles')
    @include('pdf.partials.document-styles')
    .clause-title { font-weight: 700; margin-top: 8pt; page-break-after: avoid; }
    .clause { font-size: 8.5pt; line-height: 1.35; white-space: pre-line; }
    .signatures { margin-top: 30pt; page-break-inside: avoid; }
    .signatures .sign { width: 47%; }
    .signatures .rule { margin-top: 34pt; border-top: 1px solid #121212; padding-top: 4pt; }
</style>
</head>
<body>
@if ($draft)
    <div class="watermark">{{ $t('watermark') }}</div>
@endif

@include('pdf.partials.footer')

@include('pdf.partials.header')

<table class="intro">
    <tr>
        <td style="width: 58%;">
            <div class="label" style="margin-bottom: 5pt;">{{ $t('between') }}</div>
            <div class="strong" style="font-size: 9.5pt;">{{ $sender->sender_name }}</div>
            <div class="label" style="margin: 7pt 0 5pt 0;">{{ $t('and') }}</div>
            @include('pdf.partials.client')
        </td>
        <td>
            <table class="meta">
                <tr><td class="label">{{ $t('number') }}</td><td class="mono">{{ $document->number ?? '—' }}</td></tr>
                <tr><td class="label">{{ $t('date') }}</td><td class="mono">{{ $document->sent_on?->format('d.m.Y') ?? '—' }}</td></tr>
            </table>
        </td>
    </tr>
</table>

<h1>{{ $t('contract') }}@if ($document->number) {{ $document->number }}@endif @if ($draft)&nbsp;<span class="status">{{ $t('draft') }}</span>@endif</h1>
<div class="subject">{{ $document->title }}</div>
@if (filled($document->summary))
    <div class="note">{{ $document->summary }}</div>
@endif

@include('pdf.partials.scope')

@if ($document->starts_on || $document->delivers_on)
    <table class="meta" style="margin-top: 20pt;">
        @if ($document->starts_on)
            <tr><td class="label">{{ $t('start') }}</td><td class="mono">{{ $document->starts_on->format('d.m.Y') }}</td></tr>
        @endif
        @if ($document->delivers_on)
            <tr><td class="label">{{ $t('delivery') }}</td><td class="mono">{{ $document->delivers_on->format('d.m.Y') }}</td></tr>
        @endif
    </table>
@endif

@if ($clauses !== [])
    <h2>{{ $t('terms') }}</h2>
    @foreach ($clauses as $clause)
        <div class="clause-title">{{ $loop->iteration }}. {{ $clause['title'] }}</div>
        <div class="clause">{{ trim($clause['body']) }}</div>
    @endforeach
@endif

<table class="signatures">
    <tr>
        @foreach ([$sender->sender_name, $client->name] as $party)
            <td class="sign">
                <div class="strong">{{ $party }}</div>
                <div class="label rule">{{ $t('place_and_date') }}</div>
                <div class="label rule">{{ $t('signature') }}</div>
            </td>
            @if ($loop->first)<td style="width: 6%;"></td>@endif
        @endforeach
    </tr>
</table>
</body>
</html>

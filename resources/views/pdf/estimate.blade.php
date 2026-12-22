@php
    $t = fn (string $key): string => __("document.$key", [], $locale);
@endphp
<!DOCTYPE html>
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<title>{{ $t('estimate') }} {{ $document->number }}</title>
<style>
    @include('pdf.partials.styles')
    @include('pdf.partials.document-styles')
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
            <div class="label" style="margin-bottom: 5pt;">{{ $t('for') }}</div>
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

<h1>{{ $t('estimate') }}@if ($document->number) {{ $document->number }}@endif @if ($draft)&nbsp;<span class="status">{{ $t('draft') }}</span>@endif</h1>
<div class="subject">{{ $document->title }}</div>
@if (filled($document->summary))
    <div class="note">{{ $document->summary }}</div>
@endif

@include('pdf.partials.scope')

@if ($document->valid_until)
    <div style="margin-top: 20pt;">{{ $t('valid_until') }} <span class="strong">{{ $document->valid_until->format('d.m.Y') }}</span></div>
@endif
</body>
</html>

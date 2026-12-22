{{-- Work, costs, totals and exclusions: the part an Estimate and its Contract have in common. --}}
@php
    use App\Domain\Documents\DocumentTotals;
    use App\Enums\ChecklistState;
    use App\Enums\CostFrequency;
    use App\Support\Chf;

    $lines = fn (?string $text): array => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $text)), fn (string $line): bool => $line !== ''));
    $excluded = array_column(array_filter($checklist, fn (array $item): bool => $item['state'] === ChecklistState::NotIncluded->value), 'label');
    $hasYearly = in_array(CostFrequency::Yearly->value, array_column($costs, 'frequency'), true);
    $withHours = $showHours && in_array('hours', array_column($sections, 'pricing'), true);
@endphp

<table class="lines">
    <tr class="section first-section keep">
        <td class="title">{{ $t('work') }}</td>
        <td class="label num col-qty">{{ $withHours ? $t('hours') : '' }}</td>
        <td class="label num col-unit">{{ $withHours ? $t('rate') : '' }}</td>
        <td class="label num col-amount">{{ $t('amount') }}</td>
    </tr>
    @foreach ($sections as $section)
        @php
            $cents = DocumentTotals::sectionCents($section);
            $showRate = $showHours && $section['pricing'] === 'hours' && $cents !== null;
        @endphp
        <tr class="line keep">
            <td class="strong">{{ $section['title'] }}</td>
            <td class="mono num">{{ $showRate ? $section['hours'] : '' }}</td>
            <td class="mono num">{{ $showRate ? Chf::format($section['rate_cents']).$t('per_hour') : '' }}</td>
            <td class="mono num">{{ $cents === null ? '—' : Chf::format($cents) }}</td>
        </tr>
        {{-- One row per bullet: dompdf cannot split a row, so a long section would run off the page. --}}
        @forelse ($lines($section['bullets']) as $line)
            <tr>
                <td class="{{ $loop->last ? 'end' : '' }}" colspan="4"><div class="bullet">•&nbsp;&nbsp;{{ $line }}</div></td>
            </tr>
        @empty
            <tr><td class="end" colspan="4"></td></tr>
        @endforelse
    @endforeach

    @if ($costs !== [])
        <tr class="section keep">
            <td class="title" colspan="3">{{ $t('costs') }}</td>
            <td class="label num col-amount">{{ $t('amount') }}</td>
        </tr>
        @foreach ($costs as $cost)
            <tr class="line">
                <td class="end" colspan="2">{{ $cost['description'] }}</td>
                <td class="end num muted">{{ $t($cost['frequency']) }}</td>
                <td class="mono num end">{{ Chf::format($cost['amount_cents']) }}</td>
            </tr>
        @endforeach
    @endif
</table>

<table class="totals">
    <tr class="total">
        <td class="spacer"></td>
        <td class="word">{{ $t('one_off_total') }}</td>
        <td class="amount num">{{ Chf::format($totals->oneOffCents) }}</td>
    </tr>
    @if ($hasYearly)
        <tr>
            <td class="spacer"></td>
            <td class="strong" style="padding-top: 8pt;">{{ $t('yearly_total') }}</td>
            <td class="mono num" style="padding-top: 8pt;">{{ Chf::format($totals->yearlyCents) }}</td>
        </tr>
    @endif
</table>

@if ($excluded !== [])
    <h2>{{ $t('not_included') }}</h2>
    @foreach ($excluded as $label)
        <div class="bullet">•&nbsp;&nbsp;{{ $label }}</div>
    @endforeach
@endif

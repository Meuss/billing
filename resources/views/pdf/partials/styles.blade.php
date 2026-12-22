{{-- Page, fonts and classes shared by every branded PDF. dompdf: tables only, no flexbox or grid (ADR 0001). --}}
    @font-face { font-family: 'Schibsted Grotesk'; font-weight: 400; font-style: normal; src: url('{{ $fonts }}/SchibstedGrotesk-Regular.ttf') format('truetype'); }
    @font-face { font-family: 'Schibsted Grotesk'; font-weight: 700; font-style: normal; src: url('{{ $fonts }}/SchibstedGrotesk-Bold.ttf') format('truetype'); }
    @font-face { font-family: 'Schibsted Grotesk'; font-weight: 800; font-style: normal; src: url('{{ $fonts }}/SchibstedGrotesk-ExtraBold.ttf') format('truetype'); }
    @font-face { font-family: 'DM Mono'; font-weight: 400; font-style: normal; src: url('{{ $fonts }}/DMMono-Medium.ttf') format('truetype'); }

    @page { margin: 44pt 50pt 84pt 50pt; }
    body { font-family: 'Schibsted Grotesk'; font-size: 9pt; line-height: 1.25; color: #121212; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 0; vertical-align: top; text-align: left; font-weight: 400; }

    .label { font-family: 'DM Mono'; font-size: 6.5pt; text-transform: uppercase; letter-spacing: 0.12em; color: #6b6b67; }
    .mono { font-family: 'DM Mono'; font-size: 8.5pt; }
    .num { text-align: right; white-space: nowrap; }
    .muted { color: #6b6b67; }
    .strong { font-weight: 700; }

    .sender { text-align: right; font-size: 8pt; line-height: 1.3; }
    .sender .name { font-weight: 700; font-size: 9pt; }

    .intro { margin-top: 34pt; }
    .client { font-size: 9.5pt; line-height: 1.3; }
    .client .name { font-weight: 700; }
    .meta td { padding: 1.5pt 0; }
    .meta td.label { width: 70pt; padding-top: 3.5pt; }

    h1 { font-weight: 800; font-size: 24pt; letter-spacing: -0.02em; line-height: 1; margin: 30pt 0 0 0; }
    h1 .status { font-family: 'DM Mono'; font-weight: 400; font-size: 7pt; letter-spacing: 0.12em; text-transform: uppercase; color: #6b6b67; }
    .note { margin-top: 8pt; font-size: 9pt; white-space: pre-line; }

    .lines { margin-top: 20pt; }
    .lines .section td { padding: 16pt 0 4pt 0; border-bottom: 1px solid #e5e5e2; }
    .lines .section td.title { font-weight: 700; font-size: 10pt; padding-bottom: 4pt; }
    .lines .section td.label { vertical-align: bottom; padding-bottom: 5.5pt; }
    .lines tr.first-section td { padding-top: 0; }
    .lines .line td { padding: 6pt 0 2pt 0; }
    .lines td.end { border-bottom: 1px solid #e5e5e2; padding-bottom: 6pt; }
    .lines .col-qty { width: 56pt; }
    .lines .col-unit { width: 86pt; }
    .lines .col-amount { width: 86pt; }

    .totals { margin-top: 14pt; }
    .totals .spacer { width: 52%; }
    .totals td { padding: 2.5pt 0; }
    .totals td.label { padding-top: 4.5pt; }
    .totals tr.total td { padding-top: 9pt; padding-bottom: 7pt; border-bottom: 2px solid #ff6a13; }
    .totals tr.total td.word { font-weight: 800; font-size: 13pt; letter-spacing: -0.02em; }
    .totals tr.total td.amount { font-family: 'DM Mono'; font-size: 12pt; padding-top: 10.5pt; }
    .totals tr.total td.spacer { border-bottom: none; }

    .footer { position: fixed; left: 0; right: 0; bottom: -50pt; height: 30pt; border-top: 1px solid #e5e5e2; padding-top: 8pt; font-size: 7.5pt; color: #6b6b67; }
    .footer td { vertical-align: top; }
    .footer .iban { text-align: right; white-space: nowrap; }

    .watermark { position: fixed; top: 300pt; left: -40pt; right: -40pt; text-align: center; font-weight: 800; font-size: 96pt; letter-spacing: 0.04em; color: #f1f0ed; transform: rotate(-32deg); z-index: -1; }

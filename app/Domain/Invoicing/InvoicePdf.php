<?php

namespace App\Domain\Invoicing;

use App\Enums\DiscountType;
use App\Enums\InvoiceLineType;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\PdfRenderer;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Renders the branded Invoice PDF.
 *
 * A draft is rendered from live data with a watermark. An issued Invoice is rendered once, from its
 * frozen line values, when it is sent; afterwards it is only ever served from the stored file.
 */
class InvoicePdf
{
    public const DISK = 'local';

    public const DIRECTORY = 'invoices';

    public function __construct(private PdfRenderer $renderer) {}

    /** The PDF bytes. */
    public function render(Invoice $invoice, bool $draft): string
    {
        return $this->renderer->render('pdf.invoice', $this->viewData($invoice, $draft));
    }

    /** Renders the issued Invoice and keeps it under invoices/{number}.pdf on the private disk; returns the path. */
    public function store(Invoice $invoice): string
    {
        $path = self::DIRECTORY.'/'.$invoice->number.'.pdf';
        // The disk reports a failed write by returning false; throwing undoes the send.
        if (! Storage::disk(self::DISK)->put($path, $this->render($invoice, draft: false))) {
            throw new DomainException('The PDF could not be saved.');
        }
        $invoice->forceFill(['pdf_path' => $path])->save();

        return $path;
    }

    public static function filename(Invoice $invoice): string
    {
        return $invoice->isDraft() ? "draft-{$invoice->getKey()}.pdf" : "{$invoice->number}.pdf";
    }

    /** @return array<string, mixed> */
    private function viewData(Invoice $invoice, bool $draft): array
    {
        // Fresh queries: Task Line hours of a draft follow the live Time Entries.
        $invoice->load([
            'client',
            'lines.project',
            'lines.expense',
            'lines.task.timeEntries' => fn ($entries) => $entries->orderBy('started_at'),
        ]);
        $lines = $invoice->lines;
        $locale = ($invoice->isDraft() ? $invoice->client->language : $invoice->language)->value;

        return [
            'invoice' => $invoice,
            'client' => $invoice->client,
            'draft' => $draft,
            'locale' => $locale,
            'projectGroups' => $lines->where('type', InvoiceLineType::Task)
                ->groupBy(fn (InvoiceLine $line) => $line->project_id)
                ->map(fn (Collection $group) => ['name' => $group->first()->project?->name, 'lines' => $group->values()])
                ->values(),
            'expenseLines' => $lines->where('type', InvoiceLineType::Expense)->values(),
            'itemLines' => $lines->where('type', InvoiceLineType::Item)->values(),
            'totals' => InvoiceTotals::for($invoice),
            'discountLabel' => self::discountLabel($invoice, $locale),
        ];
    }

    /** "CH9300762011623852957" → "CH93 0076 2011 6238 5295 7". */
    public static function formatIban(string $iban): string
    {
        return trim(chunk_split(strtoupper(preg_replace('/\s+/', '', $iban)), 4, ' '));
    }

    private static function discountLabel(Invoice $invoice, string $locale): string
    {
        $label = __('invoice.discount', [], $locale);
        if ($invoice->discount_type !== DiscountType::Percent) {
            return $label;
        }
        // Basis points: 1000 → "10", 1250 → "12.5".
        $fraction = rtrim(str_pad((string) ($invoice->discount_value % 100), 2, '0', STR_PAD_LEFT), '0');
        $percent = intdiv($invoice->discount_value, 100).($fraction === '' ? '' : '.'.$fraction);

        // French typesetting puts a (non-breaking) space before the percent sign.
        return $label.' '.$percent.($locale === 'fr' ? "\u{00A0}%" : '%');
    }
}

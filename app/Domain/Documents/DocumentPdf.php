<?php

namespace App\Domain\Documents;

use App\Models\Contract;
use App\Models\Estimate;
use App\Support\PdfRenderer;
use DomainException;
use Illuminate\Support\Facades\Storage;

/**
 * The branded PDF of an Estimate or Contract. A draft is rendered fresh with a watermark; a sent
 * document is rendered once, when it is sent, and afterwards only ever served from the stored file.
 *
 * @template T of Estimate|Contract
 */
abstract class DocumentPdf
{
    public const DISK = 'local';

    /** Blade view, e.g. "pdf.estimate". */
    protected const VIEW = '';

    /** Directory on the private disk. */
    protected const DIRECTORY = '';

    public function __construct(private PdfRenderer $renderer) {}

    /**
     * The PDF bytes.
     *
     * @param  T  $document
     */
    public function render(Estimate|Contract $document, bool $draft): string
    {
        return $this->renderer->render(static::VIEW, $this->viewData($document, $draft));
    }

    /** @param  T  $document */
    public function html(Estimate|Contract $document, bool $draft): string
    {
        return $this->renderer->html(static::VIEW, $this->viewData($document, $draft));
    }

    /**
     * Renders the sent document and keeps it on the private disk; returns the path.
     *
     * @param  T  $document
     */
    public function store(Estimate|Contract $document): string
    {
        $path = static::DIRECTORY.'/'.$document->number.'.pdf';
        // The disk reports a failed write by returning false; throwing undoes the send.
        if (! Storage::disk(self::DISK)->put($path, $this->render($document, draft: false))) {
            throw new DomainException('The PDF could not be saved.');
        }
        $document->forceFill(['pdf_path' => $path])->save();

        return $path;
    }

    /** @param  T  $document */
    public static function filename(Estimate|Contract $document): string
    {
        return $document->isDraft() ? "draft-{$document->getKey()}.pdf" : "{$document->number}.pdf";
    }

    /**
     * What to serve: a fresh draft, or the stored file (null when it is missing).
     *
     * @param  T  $document
     */
    public function bytes(Estimate|Contract $document): ?string
    {
        if ($document->isDraft()) {
            return $this->render($document, draft: true);
        }

        return $document->pdf_path ? Storage::disk(self::DISK)->get($document->pdf_path) : null;
    }

    /** @return array<string, mixed> */
    private function viewData(Estimate|Contract $document, bool $draft): array
    {
        return [
            'document' => $document,
            'client' => $document->client,
            'draft' => $draft,
            'locale' => $document->language->value,
            'sections' => $document->sections,
            'costs' => $document->costs,
            'checklist' => $document->checklist,
            'showHours' => $document->show_hours,
            'totals' => $document->totals(),
        ];
    }
}

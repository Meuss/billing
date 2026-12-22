<?php

namespace App\Support;

use App\Domain\Invoicing\InvoicePdf;
use App\Settings\BillingSettings;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Support\Facades\File;

/** Turns a Blade view into a branded PDF with dompdf (ADR 0001). */
class PdfRenderer
{
    public function __construct(private BillingSettings $settings) {}

    /**
     * The PDF bytes.
     *
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data): string
    {
        $fontCache = storage_path('fonts');
        File::ensureDirectoryExists($fontCache);
        $tempDir = storage_path('app/dompdf-tmp');
        File::ensureDirectoryExists($tempDir);

        $dompdf = new Dompdf(new Options([
            'fontDir' => $fontCache,
            'fontCache' => $fontCache,
            'tempDir' => $tempDir,
            'chroot' => [resource_path('fonts/pdf'), public_path('brand')],
            'isRemoteEnabled' => false,
            'isFontSubsettingEnabled' => true,
            'defaultFont' => 'Schibsted Grotesk',
            'defaultPaperSize' => 'a4',
        ]));
        $dompdf->loadHtml($this->html($view, $data));
        $dompdf->render();

        return $dompdf->output();
    }

    /**
     * The view with the sender and brand assets every PDF needs.
     *
     * @param  array<string, mixed>  $data
     */
    public function html(string $view, array $data): string
    {
        return view($view, [
            'sender' => $this->settings,
            'iban' => InvoicePdf::formatIban($this->settings->sender_iban),
            'logo' => public_path('brand/logo-color.png'),
            'fonts' => resource_path('fonts/pdf'),
            ...$data,
        ])->render();
    }
}

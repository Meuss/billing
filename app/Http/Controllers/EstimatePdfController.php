<?php

namespace App\Http\Controllers;

use App\Domain\Documents\EstimatePdf;
use App\Models\Estimate;
use Illuminate\Http\Response;

class EstimatePdfController extends Controller
{
    /** A draft is rendered fresh with its watermark; a sent Estimate is always the PDF stored when it was sent. */
    public function __invoke(Estimate $estimate, EstimatePdf $pdf): Response
    {
        $bytes = $pdf->bytes($estimate);
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.EstimatePdf::filename($estimate).'"',
        ]);
    }
}

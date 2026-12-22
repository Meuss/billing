<?php

namespace App\Http\Controllers;

use App\Domain\Documents\ContractPdf;
use App\Models\Contract;
use Illuminate\Http\Response;

class ContractPdfController extends Controller
{
    /** A draft is rendered fresh with its watermark; a sent Contract is always the PDF stored when it was sent. */
    public function __invoke(Contract $contract, ContractPdf $pdf): Response
    {
        $bytes = $pdf->bytes($contract);
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.ContractPdf::filename($contract).'"',
        ]);
    }
}

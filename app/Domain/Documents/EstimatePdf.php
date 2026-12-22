<?php

namespace App\Domain\Documents;

use App\Models\Estimate;

/** @extends DocumentPdf<Estimate> */
class EstimatePdf extends DocumentPdf
{
    protected const VIEW = 'pdf.estimate';

    protected const DIRECTORY = 'estimates';
}

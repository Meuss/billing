<?php

namespace App\Domain\Documents;

use App\Models\Contract;

/** @extends DocumentPdf<Contract> */
class ContractPdf extends DocumentPdf
{
    protected const VIEW = 'pdf.contract';

    protected const DIRECTORY = 'contracts';
}

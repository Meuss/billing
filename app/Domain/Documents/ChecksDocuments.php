<?php

namespace App\Domain\Documents;

use BackedEnum;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/** Row locking and date rules shared by the Estimate and Contract lifecycles. */
trait ChecksDocuments
{
    /** Locks the document's row, reloads it and checks its status. */
    private function lock(Model $document, BackedEnum $expected): void
    {
        $document->newQuery()->whereKey($document->getKey())->lockForUpdate()->firstOrFail();
        $document->refresh();

        if ($document->status !== $expected) {
            throw new DomainException("This action needs status \"{$expected->label()}\"; this document is \"{$document->status->label()}\".");
        }
    }

    private function assertNotFuture(CarbonImmutable $date): void
    {
        if ($date->startOfDay()->greaterThan(today())) {
            throw new DomainException('The date cannot be in the future.');
        }
    }

    /** From the sent date up to today. */
    private function assertAfterSent(Model $document, CarbonImmutable $date): void
    {
        $this->assertNotFuture($date);
        if ($date->startOfDay()->lessThan($document->sent_on)) {
            throw new DomainException('The date cannot be earlier than the sent date.');
        }
    }
}

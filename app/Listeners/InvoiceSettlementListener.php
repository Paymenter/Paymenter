<?php

namespace App\Listeners;

use App\Events\AdjustmentNote\Created as AdjustmentNoteCreated;
use App\Events\AdjustmentNote\Updated as AdjustmentNoteUpdated;
use App\Events\InvoiceTransaction\Created as InvoiceTransactionCreated;
use App\Events\InvoiceTransaction\Updated as InvoiceTransactionUpdated;
use App\Models\Invoice;

class InvoiceSettlementListener
{
    /**
     * Handle invoice transaction and adjustment note changes.
     */
    public function handle(AdjustmentNoteCreated|AdjustmentNoteUpdated|InvoiceTransactionCreated|InvoiceTransactionUpdated $event): void
    {
        $record = match (true) {
            $event instanceof AdjustmentNoteCreated,
            $event instanceof AdjustmentNoteUpdated => $event->adjustmentNote,
            default => $event->invoiceTransaction,
        };

        // Only take the lock when the invoice appears eligible for settlement.
        if (!$this->canSettle($record->invoice()->firstOrFail())) {
            return;
        }

        $record->getConnection()->transaction(function () use ($record) {
            $invoice = $record->invoice()->lockForUpdate()->firstOrFail();

            if ($this->canSettle($invoice)) {
                $invoice->status = Invoice::STATUS_PAID;
                $invoice->save();
            }
        });
    }

    private function canSettle(Invoice $invoice): bool
    {
        return $invoice->status !== Invoice::STATUS_PAID && $invoice->status !== Invoice::STATUS_CANCELLED && $invoice->remaining <= 0;
    }
}

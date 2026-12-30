<?php

namespace App\Listeners;

use App\Events\ServiceCancellation\Created;
use App\Jobs\Server\TerminateJob;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

class CancellationCreatedListener implements ShouldQueue
{
    /**
     * Handle the event.
     */
    public function handle(Created $event): void
    {
        if ($event->cancellation->type == 'immediate') {
            if (in_array($event->cancellation->service->status, [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED])) {
                TerminateJob::dispatch($event->cancellation->service);
            }

            $event->cancellation->service->update([
                'status' => 'cancelled',
            ]);

            $pending = $event->cancellation->service->invoices()->where('status', Invoice::STATUS_PENDING);
            $invoices = (clone $pending)->distinct()->get();
            $pending->update(['status' => Invoice::STATUS_CANCELLED]);

            if ($event->cancellation->service->product->stock !== null) {
                $event->cancellation->service->product->increment('stock', $event->cancellation->service->quantity);
            }

            foreach ($invoices as $invoice) {
                if ($invoice->transactions()->exists() || $invoice->adjustmentNotes()->exists()) {
                    continue;
                }

                $otherItems = $invoice->items->reject(fn (InvoiceItem $item) => $item->reference_type === Service::class
                    && $item->reference_id == $event->cancellation->service_id);
                if ($otherItems->isEmpty() || !$otherItems->every(function ($item) use ($invoice) {
                    $peer = $item->reference_type === Service::class ? $item->reference : null;

                    return $peer instanceof Service && $peer->status === Service::STATUS_PENDING
                        && $peer->user_id == $invoice->user_id && $item->price > 0 && $item->quantity > 0;
                })) {
                    continue;
                }

                DB::transaction(function () use ($invoice, $otherItems) {
                    $replacement = Invoice::create($invoice->only(['user_id', 'currency_code', 'due_at']) + ['status' => Invoice::STATUS_DRAFT]);
                    foreach ($otherItems as $item) {
                        $replacement->items()->save($item->replicate(['invoice_id']));
                    }
                    $replacement->update(['status' => Invoice::STATUS_PENDING]);
                });
            }
        }
        // If the cancellation is scheduled, we don't need to do anything as it will be handled by the cron job
    }
}

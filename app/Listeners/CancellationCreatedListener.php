<?php

namespace App\Listeners;

use App\Events\ServiceCancellation\Created;
use App\Jobs\Server\TerminateJob;
use App\Models\Service;
use Illuminate\Contracts\Queue\ShouldQueue;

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

            $event->cancellation->service->invoices()->where('status', 'pending')->update(['status' => 'cancelled']);

            if ($event->cancellation->service->product->stock !== null) {
                $event->cancellation->service->product->increment('stock', $event->cancellation->service->quantity);
            }
        }
        // If the cancellation is scheduled, the cron job ends the service. Only its open renewal invoice has to go now,
        // because paying it would renew the service
        if ($event->cancellation->type == 'end_of_period') {
            $service = $event->cancellation->service;

            if ($service->expires_at && in_array($service->status, [Service::STATUS_ACTIVE, Service::STATUS_SUSPENDED])) {
                $service->cancelUnpaidInvoices('Service cancelled at the end of the billing period.');
            }
        }
    }
}

<?php

namespace App\Services\Service;

use App\Jobs\Server\CreateJob;
use App\Jobs\Server\UnsuspendJob;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use Illuminate\Support\Facades\DB;

class RenewServiceService
{
    /**
     * Handle the service renewal.
     *
     * @return void
     */
    public function handle(Service $service)
    {
        if ($service->product->server) {
            if ($service->status == Service::STATUS_SUSPENDED) {
                UnsuspendJob::dispatch($service);
            } elseif ($service->status == Service::STATUS_PENDING) {
                CreateJob::dispatch($service);
            }
        }

        DB::transaction(function () use ($service) {
            $service->expires_at = $service->calculateNextDueDate();
            $service->status = Service::STATUS_ACTIVE;
            $service->save();

            $service->upgrade()->where('status', ServiceUpgrade::STATUS_PENDING)->get()->each(function ($upgrade) use ($service) {
                $invoice = Invoice::whereKey($upgrade->invoice_id)
                    ->where('status', Invoice::STATUS_PENDING)
                    ->lockForUpdate()
                    ->first();

                if (!$invoice) {
                    return;
                }

                $upgrade->setRelation('service', $service);
                $price = $upgrade->calculatePrice()->price;

                $invoice->items()
                    ->where('reference_type', ServiceUpgrade::class)
                    ->where('reference_id', $upgrade->id)
                    ->get()
                    ->each(fn ($item) => $item->update(['price' => $price]));
            });
        });
    }
}

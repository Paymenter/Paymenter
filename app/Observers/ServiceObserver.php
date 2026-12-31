<?php

namespace App\Observers;

use App\Events\Service as ServiceEvent;
use App\Models\BillingAgreement;
use App\Models\Service;

class ServiceObserver
{
    /**
     * Handle the Service "created" event.
     */
    public function created(Service $service): void
    {
        event(new ServiceEvent\Created($service));
    }

    /**
     * Handle the Service "updating" event.
     */
    public function updating(Service $service): void
    {
        // A saved payment method belongs to one user, so it must not follow the service to someone else
        if ($service->isDirty('user_id') && $service->billing_agreement_id
            && BillingAgreement::whereKey($service->billing_agreement_id)->value('user_id') != $service->user_id) {
            $service->billing_agreement_id = null;
        }
    }

    /**
     * Handle the Service "updated" event.
     */
    public function updated(Service $service): void
    {
        event(new ServiceEvent\Updated($service));
    }

    /**
     * Handle the Service "deleted" event.
     */
    public function deleted(Service $service): void
    {
        event(new ServiceEvent\Deleted($service));
    }
}

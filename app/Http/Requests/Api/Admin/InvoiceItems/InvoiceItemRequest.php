<?php

namespace App\Http\Requests\Api\Admin\InvoiceItems;

use App\Http\Requests\Api\Admin\AdminApiRequest;
use App\Models\Credit;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use Closure;

abstract class InvoiceItemRequest extends AdminApiRequest
{
    protected function authorizeInvoice(?Invoice $invoice): bool
    {
        if (!parent::authorize()) {
            return false;
        }

        if (!$invoice || !config('settings.immutable_invoices_enabled', false)) {
            return true;
        }

        return $invoice->status === Invoice::STATUS_DRAFT;
    }

    protected function authorizeInvoiceItem(): bool
    {
        $invoiceItem = $this->route('invoice_item');
        if (!$invoiceItem instanceof InvoiceItem && is_numeric($invoiceItem)) {
            $invoiceItem = InvoiceItem::find($invoiceItem);
        }

        $invoice = $invoiceItem instanceof InvoiceItem ? $invoiceItem->invoice : null;

        return $this->authorizeInvoice($invoice);
    }

    /**
     * Models an invoice item may reference. A paid credit item adds balance to the user's account,
     * so it needs a credits permission as well.
     */
    protected function referenceTypes(): array
    {
        $types = [Service::class, ServiceUpgrade::class];

        if ($this->hasApiPermission('admin.credits.create')) {
            $types[] = Credit::class;
        }

        return $types;
    }

    protected function referenceIdRule(): Closure
    {
        return function ($attribute, $value, $fail) {
            $type = $this->input('reference_type');
            if (!$type) {
                return;
            }
            if (!$value) {
                $fail('The reference_id field is required when reference_type is provided.');
            } elseif (in_array($type, $this->referenceTypes(), true) && !$type::whereKey($value)->exists()) {
                $fail('The selected reference_id is invalid for the given reference_type.');
            }
        };
    }
}

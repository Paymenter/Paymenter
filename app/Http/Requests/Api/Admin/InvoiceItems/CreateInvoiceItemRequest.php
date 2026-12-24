<?php

namespace App\Http\Requests\Api\Admin\InvoiceItems;

use App\Models\Invoice;
use Illuminate\Validation\Rule;

class CreateInvoiceItemRequest extends InvoiceItemRequest
{
    protected $permission = 'invoice_items.create';

    public function authorize(): bool
    {
        $invoiceId = $this->input('invoice_id');
        $invoice = $invoiceId ? Invoice::find($invoiceId) : null;

        return $this->authorizeInvoice($invoice);
    }

    public function rules(): array
    {
        return [
            'invoice_id' => 'required|exists:invoices,id',
            'description' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'quantity' => 'required|integer|min:1',
            'reference_type' => ['nullable', 'string', Rule::in($this->referenceTypes())],
            'reference_id' => ['nullable', 'integer', $this->referenceIdRule()],
        ];
    }

    public function prepareForValidation()
    {
        $this->mergeIfMissing([
            'status' => 'pending', // Default status to 'pending' if not provided
        ]);
    }
}

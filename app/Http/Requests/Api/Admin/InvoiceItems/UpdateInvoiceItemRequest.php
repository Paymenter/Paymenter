<?php

namespace App\Http\Requests\Api\Admin\InvoiceItems;

use Illuminate\Validation\Rule;

class UpdateInvoiceItemRequest extends InvoiceItemRequest
{
    protected $permission = 'invoice_items.update';

    public function authorize(): bool
    {
        return $this->authorizeInvoiceItem();
    }

    public function rules(): array
    {
        return [
            'description' => 'sometimes|string|max:255',
            'quantity' => 'sometimes|integer|min:1',
            'price' => 'sometimes|numeric|min:0',
            'reference_type' => ['sometimes', 'string', Rule::in($this->referenceTypes())],
            'reference_id' => ['sometimes', 'integer', $this->referenceIdRule()],
        ];
    }
}

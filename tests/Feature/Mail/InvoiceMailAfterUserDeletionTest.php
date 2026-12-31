<?php

namespace Tests\Feature\Mail;

use App\Events\Invoice\Paid;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvoiceMailAfterUserDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_paying_an_invoice_whose_user_was_deleted_does_not_throw(): void
    {
        Mail::fake();

        $user = User::factory()->create();
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'currency_code' => 'USD',
        ]);
        $invoice->items()->create([
            'description' => 'Monthly plan',
            'quantity' => 1,
            'price' => 10.00,
        ]);

        // invoices.user_id is nullOnDelete, so the invoice outlives the user
        $user->delete();
        $invoice->refresh();
        $this->assertNull($invoice->user);

        // this used to blow up in the listener with a TypeError
        event(new Paid($invoice));

        Mail::assertNothingOutgoing();
    }
}

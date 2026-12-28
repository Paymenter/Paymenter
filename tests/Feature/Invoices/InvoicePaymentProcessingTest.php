<?php

namespace Tests\Feature\Invoices;

use App\Enums\AdjustmentNoteType;
use App\Enums\InvoiceTransactionStatus;
use App\Helpers\ExtensionHelper;
use App\Helpers\NotificationHelper;
use App\Mail\Mail as InvoiceMail;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class InvoicePaymentProcessingTest extends TestCase
{
    use RefreshDatabase;

    private function createInvoiceWithItem($total = 100.00)
    {
        $user = User::factory()->create();
        $invoice = Invoice::factory()->create(['user_id' => $user->id, 'status' => 'pending']);

        $invoice->items()->create([
            'description' => 'Test Item',
            'quantity' => 1,
            'price' => $total,
        ]);

        return $invoice->fresh();
    }

    public function test_invoice_email_is_queued_when_the_service_no_longer_exists(): void
    {
        $invoice = $this->createInvoiceWithItem();
        $invoice->items()->first()->update(['reference_type' => Service::class, 'reference_id' => 0]);
        config(['settings.mail_disable' => false]);
        Mail::fake();

        NotificationHelper::invoicePaidNotification($invoice->user, $invoice->fresh());

        Mail::assertQueued(InvoiceMail::class, fn (InvoiceMail $mail) => $mail->hasTo($invoice->user->email) && $mail->data['has_subscription'] === false);
    }

    public function test_invoice_starts_with_draft_status()
    {
        $user = User::factory()->create();
        $invoice = Invoice::factory()->create(['user_id' => $user->id]);

        $invoice->items()->create([
            'description' => 'Test Item',
            'quantity' => 1,
            'price' => 100.00,
        ]);

        $invoice = $invoice->fresh();

        $this->assertEquals('draft', $invoice->status);
        $this->assertGreaterThan(0, $invoice->total);
    }

    public function test_pending_invoice_is_snapshotted_when_created()
    {
        config(['settings.invoice_snapshot' => true]);

        $user = User::factory()->create();
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'status' => Invoice::STATUS_PENDING,
        ]);

        $this->assertSame($user->name, $invoice->fresh()->snapshot->name);
    }

    public function test_invoice_calculates_remaining_amount_correctly()
    {
        $invoice = $this->createInvoiceWithItem(100.00);

        // No payments yet
        $this->assertEquals(100.00, $invoice->remaining);

        // Add partial payment
        $invoice->transactions()->create([
            'amount' => 30.00,
            'status' => InvoiceTransactionStatus::Succeeded,
        ]);

        $this->assertEquals(70.00, $invoice->fresh()->remaining);
    }

    public function test_invoice_totals_are_calculated_without_floating_point_errors()
    {
        $invoice = $this->createInvoiceWithItem(0.10);
        $invoice->items()->create([
            'description' => 'Second Test Item',
            'quantity' => 2,
            'price' => 0.10,
        ]);

        $invoice->refresh();

        $this->assertSame(0.30, $invoice->total);

        $invoice->transactions()->create([
            'amount' => 0.10,
            'status' => InvoiceTransactionStatus::Succeeded,
        ]);

        $this->assertSame(0.20, $invoice->fresh()->remaining);
    }

    public function test_decimal_invoice_is_marked_paid_when_the_full_amount_is_paid()
    {
        $invoice = $this->createInvoiceWithItem(179.99);
        $invoice->items()->create([
            'description' => 'Second Test Item',
            'quantity' => 1,
            'price' => 69.99,
        ]);

        ExtensionHelper::addPayment($invoice->id, 'TestGateway', 249.98);

        $invoice->refresh();

        $this->assertSame('paid', $invoice->status);
        $this->assertSame(0.0, $invoice->remaining);
    }

    public function test_successful_payment_marks_invoice_as_paid()
    {
        $invoice = $this->createInvoiceWithItem(100.00);

        // Process full payment
        ExtensionHelper::addPayment(
            $invoice->id,
            'TestGateway',
            100.00,
            fee: 2.50,
            transactionId: 'test_txn_123'
        );

        $invoice->refresh();

        $this->assertEquals('paid', $invoice->status);
        $this->assertEquals(0, $invoice->remaining);
        $this->assertEquals(1, $invoice->transactions()->count());

        $transaction = $invoice->transactions()->first();
        $this->assertEquals(100.00, $transaction->amount);
        $this->assertEquals(2.50, $transaction->fee);
        $this->assertEquals('test_txn_123', $transaction->transaction_id);
    }

    public function test_successful_payment_cannot_revert_to_failed_or_processing()
    {
        $invoice = $this->createInvoiceWithItem();
        $transaction = ExtensionHelper::addPayment($invoice, 'Stripe', 100, transactionId: 'test_txn_123');

        foreach ([InvoiceTransactionStatus::Failed, InvoiceTransactionStatus::Processing] as $status) {
            $updated = ExtensionHelper::addPayment($invoice, 'Stripe', 100, fee: 2.50, transactionId: 'test_txn_123', status: $status);

            $this->assertSame($transaction->id, $updated->id);
            $this->assertSame(InvoiceTransactionStatus::Succeeded, $updated->fresh()->status);
            $this->assertEquals(2.50, $updated->fee);
            $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
            $this->assertSame(0.0, $invoice->fresh()->remaining);
        }

        $this->assertSame(1, $invoice->transactions()->count());
    }

    public function test_failed_payment_can_progress_to_processing_and_succeeded()
    {
        $invoice = $this->createInvoiceWithItem();
        $transaction = ExtensionHelper::addFailedPayment($invoice, 'Stripe', 100, transactionId: 'test_txn_123');

        $processing = ExtensionHelper::addProcessingPayment($invoice, 'Stripe', 100, transactionId: 'test_txn_123');
        $this->assertSame($transaction->id, $processing->id);
        $this->assertSame(InvoiceTransactionStatus::Processing, $processing->fresh()->status);
        $this->assertSame(Invoice::STATUS_PENDING, $invoice->fresh()->status);

        $succeeded = ExtensionHelper::addPayment($invoice, 'Stripe', 100, transactionId: 'test_txn_123');
        $this->assertSame($transaction->id, $succeeded->id);
        $this->assertSame(InvoiceTransactionStatus::Succeeded, $succeeded->fresh()->status);
        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertSame(1, $invoice->transactions()->count());
    }

    public function test_partial_payment_keeps_invoice_pending()
    {
        $invoice = $this->createInvoiceWithItem(100.00);

        // Process partial payment
        ExtensionHelper::addPayment($invoice->id, 'TestGateway', 60.00);

        $invoice->refresh();

        $this->assertEquals('pending', $invoice->status);
        $this->assertEquals(40.00, $invoice->remaining);
    }

    public function test_overpayment_marks_invoice_as_paid()
    {
        $invoice = $this->createInvoiceWithItem(100.00);

        // Process overpayment
        ExtensionHelper::addPayment($invoice->id, 'TestGateway', 150.00);

        $invoice->refresh();

        $this->assertEquals('paid', $invoice->status);
        $this->assertEquals(-50.00, $invoice->remaining); // Credit balance
    }

    public function test_service_is_activated_when_invoice_is_paid()
    {
        $user = User::factory()->create();
        $product = $this->createProduct();

        $service = Service::factory()->create(['status' => 'pending', 'user_id' => $user->id, 'product_id' => $product->product->id, 'plan_id' => $product->plan->id]);
        $invoice = Invoice::factory()->create([
            'user_id' => $service->user_id,
            'status' => 'pending',
            'due_at' => now()->addDays(7),
            'currency_code' => $service->currency_code,
        ]);

        // Link service to invoice
        $invoice->items()->create([
            'reference_type' => Service::class,
            'reference_id' => $service->id,
            'price' => 100.00,
            'quantity' => 1,
            'description' => 'blah',
        ]);

        // Pay the invoice
        ExtensionHelper::addPayment($invoice->id, 'Stripe', 100.00);

        $service->refresh();

        $this->assertEquals('active', $service->status);
        $this->assertNotNull($service->expires_at);
    }

    public function test_refunding_a_cancelled_invoice_does_not_renew_its_service()
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $service = Service::factory()->create([
            'status' => Service::STATUS_ACTIVE,
            'user_id' => $user->id,
            'product_id' => $product->product->id,
            'plan_id' => $product->plan->id,
            'expires_at' => now()->addMonth(),
        ]);
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'status' => Invoice::STATUS_PENDING,
            'currency_code' => $service->currency_code,
        ]);

        $invoice->items()->create([
            'reference_type' => Service::class,
            'reference_id' => $service->id,
            'price' => 100.00,
            'quantity' => 1,
            'description' => 'Service renewal',
        ]);

        ExtensionHelper::addPayment($invoice->id, 'Stripe', 100.00);
        $service->refresh();
        $expiryAfterPayment = $service->expires_at->toDateString();

        $invoice->update([
            'status' => Invoice::STATUS_CANCELLED,
            'cancellation_reason' => 'Test cancellation',
        ]);

        ExtensionHelper::refundLocally($invoice->transactions()->firstOrFail(), 100.00);

        $this->assertSame(Invoice::STATUS_CANCELLED, $invoice->fresh()->status);
        $this->assertSame($expiryAfterPayment, $service->fresh()->expires_at->toDateString());
    }

    public function test_fully_credited_invoice_is_paid_and_renews_its_service()
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $service = Service::factory()->create([
            'status' => Service::STATUS_ACTIVE,
            'user_id' => $user->id,
            'product_id' => $product->product->id,
            'plan_id' => $product->plan->id,
            'expires_at' => now()->addMonth(),
        ]);
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'status' => Invoice::STATUS_PENDING,
            'currency_code' => $service->currency_code,
        ]);

        $invoice->items()->create([
            'reference_type' => Service::class,
            'reference_id' => $service->id,
            'price' => 100.00,
            'quantity' => 1,
            'description' => 'Service renewal',
        ]);
        $expectedExpiry = $service->expires_at->copy()->addMonth()->toDateString();

        $invoice->adjustmentNotes()->create([
            'type' => AdjustmentNoteType::Credit->value,
            'amount' => -100.00,
            'description' => 'Waive renewal invoice',
        ]);

        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertSame(0.0, $invoice->fresh()->remaining);
        $this->assertSame(0, $invoice->transactions()->count());
        $this->assertSame($expectedExpiry, $service->fresh()->expires_at->toDateString());
    }

    public function test_partially_credited_invoice_remains_pending()
    {
        $invoice = $this->createInvoiceWithItem(100.00);

        $invoice->adjustmentNotes()->create([
            'type' => AdjustmentNoteType::Credit->value,
            'amount' => -20.00,
            'description' => 'Partial credit',
        ]);

        $this->assertSame(Invoice::STATUS_PENDING, $invoice->fresh()->status);
        $this->assertSame(80.0, $invoice->fresh()->remaining);
    }

    public function test_invoice_handles_multiple_partial_payments()
    {
        $invoice = $this->createInvoiceWithItem(100.00);

        // First payment
        ExtensionHelper::addPayment($invoice->id, 'Stripe', 30.00);

        // Second payment
        ExtensionHelper::addPayment($invoice->id, 'PayPal', 40.00);

        // Third payment completes it
        ExtensionHelper::addPayment($invoice->id, 'Stripe', 30.00);

        $invoice->refresh();

        $this->assertEquals('paid', $invoice->status);
        $this->assertEquals(0, $invoice->remaining);
        $this->assertEquals(3, $invoice->transactions()->count());
    }

    public function test_payment_fee_is_recorded_correctly()
    {
        $invoice = $this->createInvoiceWithItem(100.00);

        ExtensionHelper::addPayment(
            $invoice->id,
            'Stripe',
            100.00,
            fee: 3.20,
            transactionId: 'pi_123'
        );

        $transaction = $invoice->transactions()->first();

        $this->assertEquals(3.20, $transaction->fee);
    }

    public function test_fee_can_be_updated_after_payment()
    {
        $invoice = $this->createInvoiceWithItem(100.00);

        // Initial payment without fee
        ExtensionHelper::addPayment(
            $invoice->id,
            'Stripe',
            100.00,
            transactionId: 'pi_123'
        );

        $transaction = $invoice->transactions()->first();
        $this->assertEquals(0, $transaction->fee);

        // Update fee (from Stripe webhook)
        ExtensionHelper::addPaymentFee('pi_123', 2.90);

        $transaction = $invoice->transactions()->first();
        $this->assertEquals(2.90, $transaction->fee);
    }
}

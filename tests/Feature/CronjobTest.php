<?php

namespace Tests\Feature;

use App\Jobs\Server\SuspendJob;
use App\Jobs\Server\TerminateJob;
use App\Mail\Mail as NotificationMail;
use App\Models\BillingAgreement;
use App\Models\Coupon;
use App\Models\EmailLog;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\Price;
use App\Models\Service;
use App\Models\Ticket;
use App\Models\TicketMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CronjobTest extends TestCase
{
    use RefreshDatabase;

    public function test_limited_coupon_expires_after_the_initial_purchase_and_last_discounted_renewal(): void
    {
        config(['settings.cronjob_invoice' => 7]);

        $user = User::factory()->create();
        $product = $this->createProduct();
        Price::where('plan_id', $product->plan->id)->update(['price' => 100]);
        $coupon = Coupon::create([
            'code' => 'TWO-CYCLES',
            'type' => 'percentage',
            'applies_to' => 'price',
            'value' => 50,
            'recurring' => 2,
        ]);
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => Service::STATUS_ACTIVE,
            'expires_at' => now()->addDays(2),
            'currency_code' => 'USD',
            'price' => 50,
            'quantity' => 1,
            'coupon_id' => $coupon->id,
        ]);

        foreach ([Invoice::STATUS_PAID, Invoice::STATUS_CANCELLED] as $status) {
            $invoice = Invoice::factory()->create([
                'user_id' => $user->id,
                'currency_code' => 'USD',
                'status' => $status,
            ]);
            $invoice->items()->create([
                'reference_id' => $service->id,
                'reference_type' => Service::class,
                'description' => 'Initial purchase',
                'quantity' => 1,
                'price' => 50,
            ]);
        }

        foreach ([50, 100, 100] as $expectedPrice) {
            $this->artisan('app:cron-job')->assertExitCode(0);

            $invoice = $service->invoices()->where('status', Invoice::STATUS_PENDING)->firstOrFail();
            $this->assertEquals($expectedPrice, $invoice->items()->firstOrFail()->price);

            DB::table('invoices')->where('id', $invoice->id)->update(['status' => Invoice::STATUS_PAID]);
            $service->update(['expires_at' => now()->addDays(2)]);
        }

        $service->update(['price' => 75]);
        $this->artisan('app:cron-job')->assertExitCode(0);
        $invoice = $service->invoices()->where('status', Invoice::STATUS_PENDING)->firstOrFail();
        $this->assertEquals(75, $invoice->items()->firstOrFail()->price);
    }

    public function test_unlimited_coupon_remains_discounted_after_multiple_paid_invoices(): void
    {
        config(['settings.cronjob_invoice' => 7]);

        $user = User::factory()->create();
        $product = $this->createProduct();
        Price::where('plan_id', $product->plan->id)->update(['price' => 100]);
        $coupon = Coupon::create([
            'code' => 'UNLIMITED',
            'type' => 'percentage',
            'applies_to' => 'price',
            'value' => 50,
            'recurring' => 0,
        ]);
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => Service::STATUS_ACTIVE,
            'expires_at' => now()->addDays(2),
            'currency_code' => 'USD',
            'price' => 50,
            'quantity' => 1,
            'coupon_id' => $coupon->id,
        ]);

        for ($i = 0; $i < 3; $i++) {
            $invoice = Invoice::factory()->create([
                'user_id' => $user->id,
                'currency_code' => 'USD',
                'status' => Invoice::STATUS_PAID,
            ]);
            $invoice->items()->create([
                'reference_id' => $service->id,
                'reference_type' => Service::class,
                'description' => 'Previous cycle',
                'quantity' => 1,
                'price' => 50,
            ]);
        }

        $this->artisan('app:cron-job')->assertExitCode(0);

        $invoice = $service->invoices()->where('status', Invoice::STATUS_PENDING)->firstOrFail();
        $this->assertEquals(50, $invoice->items()->firstOrFail()->price);
    }

    public function test_reminder_is_sent_for_pending_invoices_due_in_the_configured_number_of_days(): void
    {
        config(['settings.cronjob_invoice_reminder' => 3]);
        Mail::fake();

        $invoice = $this->createInvoiceDueInDays(3);
        $this->createInvoiceDueInDays(2);
        $this->createInvoiceDueInDays(4);
        $this->createInvoiceDueInDays(3, ['status' => Invoice::STATUS_PAID]);
        $this->createInvoiceDueInDays(3, ['status' => Invoice::STATUS_DRAFT]);

        $this->artisan('app:cron-job')->assertExitCode(0);

        $this->assertSame([$invoice->id], $this->remindedInvoiceIds());
        $this->assertDatabaseHas('cron_stats', ['key' => 'invoice_reminders_sent', 'value' => 1]);
        $this->assertStringContainsString($invoice->due_at->format('F j, Y'), EmailLog::where('subject', 'Invoice reminder')->sole()->body);

        // The next day the invoice is due in 2 days, so it is not reminded again
        $this->travel(1)->days();
        $this->artisan('app:cron-job')->assertExitCode(0);

        $this->assertCount(1, array_keys($this->remindedInvoiceIds(), $invoice->id));
    }

    public function test_reminder_is_not_sent_if_the_service_has_an_old_gateway_subscription(): void
    {
        config(['settings.cronjob_invoice_reminder' => 3]);
        Mail::fake();

        $product = $this->createProduct();
        $invoice = $this->createInvoiceDueInDays(3);
        $service = Service::factory()->create([
            'user_id' => $invoice->user_id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => Service::STATUS_ACTIVE,
            'expires_at' => now()->addDays(3),
            'currency_code' => 'USD',
            'price' => 10,
            'quantity' => 1,
            'subscription_id' => 'sub_123',
        ]);
        $invoice->items()->update(['reference_id' => $service->id, 'reference_type' => Service::class]);

        $this->artisan('app:cron-job')->assertExitCode(0);
        $this->assertSame([], $this->remindedInvoiceIds());
    }

    public function test_reminder_is_not_sent_for_an_invoice_created_in_the_same_run(): void
    {
        config(['settings.cronjob_invoice' => 7, 'settings.cronjob_invoice_reminder' => 3]);
        Mail::fake();

        $product = $this->createProduct();
        $service = Service::factory()->create([
            'user_id' => User::factory()->create()->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => Service::STATUS_ACTIVE,
            'expires_at' => now()->addDays(3),
            'currency_code' => 'USD',
            'price' => 10,
            'quantity' => 1,
        ]);

        $this->artisan('app:cron-job')->assertExitCode(0);

        $this->assertSame(1, $service->invoices()->count());
        $this->assertSame([], $this->remindedInvoiceIds());
    }

    public function test_reminder_is_sent_if_charging_the_billing_agreement_failed(): void
    {
        config(['settings.cronjob_invoice' => 7, 'settings.cronjob_invoice_reminder' => 3]);
        Mail::fake();

        $user = User::factory()->create();
        $product = $this->createProduct();
        // The extension does not exist, so charging the agreement throws
        $gateway = Gateway::create(['name' => 'Broken', 'extension' => 'BrokenGateway', 'type' => 'gateway', 'enabled' => true]);
        $agreement = BillingAgreement::create([
            'user_id' => $user->id,
            'gateway_id' => $gateway->id,
            'name' => 'Visa **** 4242',
            'external_reference' => 'pm_123',
        ]);
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => Service::STATUS_ACTIVE,
            'expires_at' => now()->addDays(6),
            'currency_code' => 'USD',
            'price' => 10,
            'quantity' => 1,
            'billing_agreement_id' => $agreement->id,
        ]);

        $this->artisan('app:cron-job')->assertExitCode(0);
        $invoice = $service->invoices()->where('status', Invoice::STATUS_PENDING)->sole();
        $this->assertDatabaseHas('email_logs', ['user_id' => $user->id, 'subject' => 'Invoice payment failed']);
        $this->assertSame([], $this->remindedInvoiceIds());

        $this->travel(3)->days();
        $this->artisan('app:cron-job')->assertExitCode(0);
        $this->assertSame([$invoice->id], $this->remindedInvoiceIds());
    }

    private function createInvoiceDueInDays(int $days, array $attributes = []): Invoice
    {
        $invoice = Invoice::factory()->create(array_merge([
            'user_id' => User::factory()->create()->id,
            'status' => Invoice::STATUS_PENDING,
            'due_at' => now()->addDays($days),
        ], $attributes));
        $invoice->items()->create(['description' => 'Item', 'quantity' => 1, 'price' => 10]);

        return $invoice;
    }

    private function remindedInvoiceIds(): array
    {
        return Mail::queued(NotificationMail::class, fn ($mail) => $mail->emailTemplate->key === 'invoice_reminder')
            ->map(fn ($mail) => $mail->data['invoice']->id)->values()->all();
    }

    /**
     * A basic unit test example.
     */
    public function test_invoices_are_created_if_due_date_is_reached(): void
    {
        // Create a user
        $user = User::factory()->create();

        // Set config cronjob_invoice
        // This is the number of days before the due date to send an invoice
        config(['settings.cronjob_invoice' => 7]);

        $product = $this->createProduct();

        // Create a subscription for the user
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'active',
            'expires_at' => now()->addDays(2)->addHour(-1), // Set expires_at to 6 days from now
            'currency_code' => 'USD',
            'price' => 10.00, // Set a price for the service
        ]);

        // Run the cron job
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Check if an invoice was created
        $this->assertDatabaseHas('invoices', [
            'user_id' => $user->id,
            'status' => 'pending',
            'due_at' => $service->expires_at,
            'currency_code' => 'USD',
        ]);
    }

    public function test_invoices_are_paid_with_credits_if_available(): void
    {
        $user = User::factory()->create();

        $user->credits()->create([
            'currency_code' => 'USD',
            'amount' => 10.00,
        ]);

        // Set config cronjob_invoice
        // This is the number of days before the due date to send an invoice
        config(['settings.cronjob_invoice' => 7]);

        $product = $this->createProduct();

        // Create a subscription for the user
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'active',
            'expires_at' => now()->addDays(2)->addHour(-1), // Set expires_at to 6 days from now
            'currency_code' => 'USD',
            'price' => 10.00, // Set a price for the service
        ]);

        // Run the cron job
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Check if an invoice was created
        $this->assertDatabaseHas('invoices', [
            'user_id' => $user->id,
            'status' => 'paid',
            'due_at' => $service->expires_at,
            'currency_code' => 'USD',
        ]);
    }

    public function test_services_are_renewed_if_price_is_zero(): void
    {
        // Create a user
        $user = User::factory()->create();

        // Set config cronjob_invoice
        // This is the number of days before the due date to send an invoice
        config(['settings.cronjob_invoice' => 7]);

        $product = $this->createProduct();

        // Create a subscription for the user
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'active',
            'expires_at' => now()->addDays(2)->addHour(-1), // Set expires_at to 6 days from now
            'currency_code' => 'USD',
            'price' => 0.00, // Set a price for the service
        ]);

        // Run the cron job
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Check if the service was renewed
        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'status' => 'active',
            'expires_at' => $service->calculateNextDueDate(),
        ]);
    }

    public function test_services_are_cancelled_if_not_paid_within_configured_days(): void
    {
        // Create a user
        $user = User::factory()->create();

        // Set config cronjob_order_cancel
        config(['settings.cronjob_order_cancel' => 7]);

        $product = $this->createProduct();

        // Create a subscription for the user
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'pending',
            'currency_code' => 'USD',
            'price' => 10.00,
            'created_at' => now()->subDays(8), // Set created_at to 8 days ago
        ]);

        // Run the cron job
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Check if the service was cancelled
        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'status' => 'cancelled',
        ]);
    }

    public function test_services_are_suspended_if_due_date_has_passed(): void
    {
        // Create a user
        $user = User::factory()->create();

        $product = $this->createProduct();

        // Making sure the cronjob_order_suspend is set to 2 days
        config(['settings.cronjob_order_suspend' => 2]);

        // Create a subscription for the user
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'active',
            'expires_at' => now()->subDays(3), // Set expires_at to 1 day ago
            'currency_code' => 'USD',
            'price' => 10.00,
        ]);

        Queue::fake();

        // Run the cron job
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Check if an invoice was created
        $this->assertDatabaseHas('invoices', [
            'user_id' => $user->id,
            'status' => 'pending',
            'due_at' => $service->expires_at,
            'currency_code' => 'USD',
        ]);

        Queue::assertPushed(SuspendJob::class, function ($job) use ($service) {
            return $job->service->id === $service->id;
        });

        // Check if the service was suspended
        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'status' => 'suspended',
        ]);
    }

    public function test_orders_are_terminated_if_due_date_is_overdue(): void
    {
        // Create a user
        $user = User::factory()->create();

        // Set config cronjob_order_terminate
        config(['settings.cronjob_order_terminate' => 14]);

        $product = $this->createProduct();

        // Create a subscription for the user
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'active',
            'expires_at' => now(), // Set expires_at to 15 days ago
            'currency_code' => 'USD',
            'price' => 10.00,
        ]);

        // Run the cron job
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Now it should have generated an invoice
        $this->assertDatabaseHas('invoices', [
            'user_id' => $user->id,
            'status' => 'pending',
            'due_at' => $service->expires_at,
            'currency_code' => 'USD',
        ]);

        // Update due date to be overdue
        $service->expires_at = now()->subDays(15);
        $service->save();

        Queue::fake();

        // Run the cron job again
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Check if the service was terminated
        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'status' => Service::STATUS_CANCELLED,
        ]);

        Queue::assertPushed(TerminateJob::class, function ($job) use ($service) {
            return $job->service->id === $service->id;
        });

        $this->assertDatabaseHas('invoices', [
            'user_id' => $user->id,
            'status' => 'cancelled',
            'currency_code' => 'USD',
        ]);
    }

    public function test_tickets_are_closed_if_no_response_for_x_days(): void
    {
        // Create a user
        $user = User::factory()->create();

        // Set config cronjob_ticket_close
        config(['settings.cronjob_close_ticket' => 7]);

        // Create a ticket for the user
        $ticket = Ticket::factory()->create([
            'user_id' => $user->id,
            'status' => 'open',
        ]);

        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'user_id' => $user->id,
            'status' => 'open',
        ]);

        $differentUser = User::factory()->create();

        // Add message
        TicketMessage::factory()->create([
            'ticket_id' => $ticket->id,
            'user_id' => $differentUser->id,
            'message' => 'This is a test message.',
            'created_at' => now()->subDays(8), // Set created_at to 8 days ago
        ]);

        // Run the cron job
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Check if the ticket was closed
        $this->assertDatabaseHas('tickets', [
            'id' => $ticket->id,
            'status' => 'closed',
        ]);
    }

    public function test_if_product_stock_is_incremented_on_termination(): void
    {
        $product = $this->createProduct(['stock' => 10]);
        $user = User::factory()->create();

        $service = Service::factory()->create([
            'product_id' => $product->product->id,
            'status' => 'suspended',
            'expires_at' => now()->subDays(15),
            'user_id' => $user->id,
            'currency_code' => 'USD',
            'price' => 10.00,
            'quantity' => 2,
        ]);

        // Run the cron job
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Check if the service was terminated
        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'status' => Service::STATUS_CANCELLED,
        ]);

        // Check if the product stock was incremented
        $this->assertDatabaseHas('products', [
            'id' => $product->product->id,
            'stock' => 10 + $service->quantity,
        ]);
    }

    public function test_if_stock_is_null_it_does_not_increment_stock()
    {
        $product = $this->createProduct(['stock' => null]);
        $user = User::factory()->create();

        $service = Service::factory()->create([
            'product_id' => $product->product->id,
            'status' => 'suspended',
            'expires_at' => now()->subDays(15),
            'user_id' => $user->id,
            'currency_code' => 'USD',
            'price' => 10.00,
        ]);

        // Run the cron job
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Check if the service was terminated
        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'status' => Service::STATUS_CANCELLED,
        ]);
    }

    public function test_if_stock_is_zero_it_does_increment_stock()
    {
        $product = $this->createProduct(['stock' => 0]);
        $user = User::factory()->create();

        $service = Service::factory()->create([
            'product_id' => $product->product->id,
            'status' => 'suspended',
            'expires_at' => now()->subDays(15),
            'user_id' => $user->id,
            'currency_code' => 'USD',
            'price' => 10.00,
        ]);

        // Run the cron job
        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        // Check if the service was terminated
        $this->assertDatabaseHas('services', [
            'id' => $service->id,
            'status' => Service::STATUS_CANCELLED,
        ]);

        // Check if the product stock was incremented
        $this->assertDatabaseHas('products', [
            'id' => $product->product->id,
            'stock' => 1,
        ]);
    }

    public function test_all_overdue_services_are_terminated_when_there_are_more_than_one_chunk(): void
    {
        config(['settings.cronjob_order_terminate' => 14]);

        $product = $this->createProduct(['stock' => null]);
        $user = User::factory()->create();

        // More rows than each()'s default chunk size of 1000
        collect(range(1, 1001))->map(fn () => [
            'user_id' => $user->id,
            'product_id' => $product->product->id,
            'plan_id' => $product->plan->id,
            'status' => 'suspended',
            'expires_at' => now()->subDays(15),
            'currency_code' => 'USD',
            'price' => 10.00,
            'created_at' => now(),
            'updated_at' => now(),
        ])->chunk(500)->each(fn ($rows) => DB::table('services')->insert($rows->values()->all()));

        Queue::fake();

        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        $this->assertSame(0, Service::where('status', 'suspended')->count());
        $this->assertSame(1001, Service::where('status', Service::STATUS_CANCELLED)->count());
        Queue::assertPushed(TerminateJob::class, 1001);
    }

    public function test_all_inactive_tickets_are_closed_when_there_are_more_than_one_chunk(): void
    {
        config(['settings.cronjob_close_ticket' => 7]);

        $user = User::factory()->create();

        collect(range(1, 1001))->map(fn ($i) => [
            'subject' => "Ticket {$i}",
            'status' => 'replied',
            'priority' => 'low',
            'user_id' => $user->id,
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDays(8),
        ])->chunk(500)->each(fn ($rows) => DB::table('tickets')->insert($rows->values()->all()));

        Ticket::pluck('id')->map(fn ($id) => [
            'ticket_id' => $id,
            'user_id' => $user->id,
            'message' => 'This is a test message.',
            'created_at' => now()->subDays(8),
            'updated_at' => now()->subDays(8),
        ])->chunk(500)->each(fn ($rows) => DB::table('ticket_messages')->insert($rows->values()->all()));

        $this->artisan('app:cron-job')
            ->assertExitCode(0);

        $this->assertSame(0, Ticket::where('status', 'replied')->count());
        $this->assertSame(1001, Ticket::where('status', 'closed')->count());
    }
}

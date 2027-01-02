<?php

namespace Tests\Unit;

use App\Helpers\ExtensionHelper;
use App\Models\Invoice;
use App\Models\Price;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceRenewalTest extends TestCase
{
    use RefreshDatabase;

    public function test_renewal_reprices_pending_upgrade_before_the_old_amount_can_pay_it(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
        [$service, $upgrade, $renewal, $upgradeInvoice] = $this->createRenewalAndUpgrade();

        $this->assertEquals(1.00, $upgradeInvoice->items()->firstOrFail()->price);

        ExtensionHelper::addPayment($renewal, null, 30);

        $this->assertSame(Invoice::STATUS_PAID, $renewal->fresh()->status);
        $this->assertEquals(30.00, $upgradeInvoice->fresh()->total);

        ExtensionHelper::addPayment($upgradeInvoice, null, 1);

        $this->assertSame(Invoice::STATUS_PENDING, $upgradeInvoice->fresh()->status);
        $this->assertEquals(29.00, $upgradeInvoice->fresh()->remaining);
        $this->assertSame(ServiceUpgrade::STATUS_PENDING, $upgrade->fresh()->status);
        $this->assertNotSame($upgrade->product_id, $service->fresh()->product_id);

        ExtensionHelper::addPayment($upgradeInvoice, null, 29);

        $this->assertSame(Invoice::STATUS_PAID, $upgradeInvoice->fresh()->status);
        $this->assertSame(ServiceUpgrade::STATUS_COMPLETED, $upgrade->fresh()->status);
        $this->assertSame($upgrade->product_id, $service->fresh()->product_id);
    }

    public function test_upgrade_paid_before_renewal_reprices_the_renewal(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
        [$service, $upgrade, $renewal, $upgradeInvoice] = $this->createRenewalAndUpgrade();

        ExtensionHelper::addPayment($upgradeInvoice, null, 1);

        $this->assertSame(ServiceUpgrade::STATUS_COMPLETED, $upgrade->fresh()->status);
        $this->assertSame($upgrade->product_id, $service->fresh()->product_id);
        $this->assertEquals(60.00, $renewal->fresh()->total);

        ExtensionHelper::addPayment($renewal, null, 60);

        $this->assertSame(Invoice::STATUS_PAID, $renewal->fresh()->status);
        $this->assertEquals(1.00, $upgradeInvoice->fresh()->total);
    }

    public function test_renewal_preserves_partial_upgrade_payments(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
        [$service, $upgrade, $renewal, $upgradeInvoice] = $this->createRenewalAndUpgrade();

        ExtensionHelper::addPayment($upgradeInvoice, null, 0.50);
        ExtensionHelper::addPayment($renewal, null, 30);

        $this->assertSame(Invoice::STATUS_PENDING, $upgradeInvoice->fresh()->status);
        $this->assertEquals(29.50, $upgradeInvoice->fresh()->remaining);
        $this->assertSame(ServiceUpgrade::STATUS_PENDING, $upgrade->fresh()->status);

        ExtensionHelper::addPayment($upgradeInvoice, null, 29.50);

        $this->assertSame(ServiceUpgrade::STATUS_COMPLETED, $upgrade->fresh()->status);
        $this->assertSame($upgrade->product_id, $service->fresh()->product_id);
    }

    public function test_renewal_only_reprices_the_pending_upgrade_item(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
        [$service, $upgrade, $renewal, $upgradeInvoice] = $this->createRenewalAndUpgrade();
        $otherItem = $upgradeInvoice->items()->create([
            'description' => 'Unrelated item',
            'price' => 5,
            'quantity' => 1,
        ]);

        ExtensionHelper::addPayment($renewal, null, 30);

        $this->assertEquals(30.00, $upgradeInvoice->items()->where('reference_id', $upgrade->id)->firstOrFail()->price);
        $this->assertEquals(5.00, $otherItem->fresh()->price);
    }

    public function test_cron_reprices_only_the_matching_pending_upgrade_item(): void
    {
        config(['app.version' => 'development']);
        [$service, , , $invoice] = $this->createRenewalAndUpgrade();
        $item = $invoice->items()->firstOrFail();
        $fee = $invoice->items()->create([
            'description' => 'Setup fee',
            'price' => 5,
            'quantity' => 1,
        ]);

        $service->update(['expires_at' => now()->addDays(15)]);
        $this->artisan('app:cron-job')->assertExitCode(0);

        $this->assertEquals(15, $item->fresh()->price);
        $this->assertEquals(5, $fee->fresh()->price);
        $this->assertEquals(20, $invoice->fresh()->total);
    }

    public function test_cron_skips_cancelled_upgrade_invoices(): void
    {
        config(['app.version' => 'development']);
        [$service, , , $invoice] = $this->createRenewalAndUpgrade();
        $item = $invoice->items()->firstOrFail();
        $invoice->update(['status' => Invoice::STATUS_CANCELLED]);
        $service->update(['expires_at' => now()->addDays(15)]);

        $this->artisan('app:cron-job')->assertExitCode(0);

        $this->assertEquals($item->price, $item->fresh()->price);
    }

    public function test_renewal_does_not_reprice_cancelled_upgrade_invoices(): void
    {
        $this->travelTo(now()->setDate(2026, 10, 10)->setTime(12, 0));
        [$service, $upgrade, $renewal, $upgradeInvoice] = $this->createRenewalAndUpgrade();
        $upgradeInvoice->update(['status' => Invoice::STATUS_CANCELLED]);

        ExtensionHelper::addPayment($renewal, null, 30);

        $this->assertEquals(1.00, $upgradeInvoice->items()->firstOrFail()->price);
        $this->assertSame(Invoice::STATUS_CANCELLED, $upgradeInvoice->fresh()->status);
    }

    public function test_service_duedate_is_set(): void
    {
        // Create a user
        $user = User::factory()->create();
        $product = $this->createProduct();

        // Create a subscription for the user
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'pending',
            'currency_code' => 'USD',
            'price' => 10.00, // Set a price for the service
        ]);

        // Create an invoice for the service renewal
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'currency_code' => 'USD',
        ]);
        $invoice->items()->create([
            'reference_id' => $service->id,
            'reference_type' => Service::class,
            'description' => 'Service Renewal',
            'quantity' => 1,
            'price' => 10.00,
        ]);

        // Process the paid invoice
        $invoice->transactions()->create([
            'amount' => 10.00,
        ]);

        $invoice->refresh();
        $service->refresh();

        $this->assertEquals('paid', $invoice->status);
        $this->assertEquals('active', $service->status);
        $this->assertNotNull($service->expires_at);
    }

    public function test_service_duedate_is_extended_when_active(): void
    {
        // Create a user
        $user = User::factory()->create();
        $product = $this->createProduct();

        // Create a subscription for the user
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'active',
            'expires_at' => now()->subDays(10),
            'currency_code' => 'USD',
            'price' => 10.00, // Set a price for the service
        ]);

        // Create an invoice for the service renewal
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'currency_code' => 'USD',
        ]);

        $invoice->items()->create([
            'reference_id' => $service->id,
            'reference_type' => Service::class,
            'description' => 'Service Renewal',
            'quantity' => 1,
            'price' => 10.00,
        ]);

        // Process the paid invoice
        $invoice->transactions()->create([
            'amount' => 10.00,
        ]);

        $invoice->refresh();
        $service->refresh();

        $this->assertEquals('paid', $invoice->status);

        $this->assertEquals('active', $service->status);
        $this->assertNotNull($service->expires_at);
        $this->assertTrue($service->expires_at <= now()->addDays(21));
    }

    public function test_service_duedate_is_set_from_now_when_suspended(): void
    {
        // Create a user
        $user = User::factory()->create();
        $product = $this->createProduct();

        // Create a subscription for the user
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'suspended',
            'expires_at' => now()->subDays(10),
            'currency_code' => 'USD',
            'price' => 10.00, // Set a price for the service
        ]);

        // Create an invoice for the service renewal
        $invoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'status' => 'pending',
            'currency_code' => 'USD',
        ]);

        $invoice->items()->create([
            'reference_id' => $service->id,
            'reference_type' => Service::class,
            'description' => 'Service Renewal',
            'quantity' => 1,
            'price' => 10.00,
        ]);

        // Process the paid invoice
        $invoice->transactions()->create([
            'amount' => 10.00,
        ]);

        $invoice->refresh();
        $service->refresh();

        $this->assertEquals('paid', $invoice->status);

        $this->assertEquals('active', $service->status);
        $this->assertNotNull($service->expires_at);

        $this->assertTrue($service->expires_at >= now()->addMonth()->addDay(-1)); // 30 days from now minus a few seconds for processing time
    }

    private function createRenewalAndUpgrade(): array
    {
        $user = User::factory()->create();
        $old = $this->createProduct();
        $new = $this->createProduct();
        Price::where('plan_id', $old->plan->id)->update(['price' => 30]);
        Price::where('plan_id', $new->plan->id)->update(['price' => 60]);

        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $old->plan->id,
            'product_id' => $old->product->id,
            'status' => Service::STATUS_ACTIVE,
            'price' => 30,
            'quantity' => 1,
            'expires_at' => now()->addDay(),
            'currency_code' => 'USD',
        ]);
        $renewal = Invoice::factory()->create([
            'user_id' => $user->id,
            'status' => Invoice::STATUS_PENDING,
            'currency_code' => 'USD',
        ]);
        $renewal->items()->create([
            'reference_type' => Service::class,
            'reference_id' => $service->id,
            'description' => 'Renewal',
            'price' => 30,
            'quantity' => 1,
        ]);

        $upgradeInvoice = Invoice::factory()->create([
            'user_id' => $user->id,
            'status' => Invoice::STATUS_PENDING,
            'currency_code' => 'USD',
        ]);
        $upgrade = ServiceUpgrade::create([
            'service_id' => $service->id,
            'product_id' => $new->product->id,
            'plan_id' => $new->plan->id,
            'invoice_id' => $upgradeInvoice->id,
            'status' => ServiceUpgrade::STATUS_PENDING,
        ]);
        $upgradeInvoice->items()->create([
            'reference_type' => ServiceUpgrade::class,
            'reference_id' => $upgrade->id,
            'description' => 'Upgrade',
            'price' => $upgrade->calculatePrice()->price,
            'quantity' => 1,
        ]);

        return [$service, $upgrade, $renewal, $upgradeInvoice];
    }
}

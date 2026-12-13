<?php

namespace Tests\Unit;

use App\Models\Invoice;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ServiceRenewalTest extends TestCase
{
    use RefreshDatabase;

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

    public function test_month_end_expiry_does_not_overflow_into_the_next_month(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();

        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'active',
            'expires_at' => '2026-01-31',
            'currency_code' => 'USD',
            'price' => 10.00,
        ]);

        // Carbon's addMonths() would return Mar 3 here
        $this->assertSame('2026-02-28 00:00:00', $service->calculateNextDueDate()->toDateTimeString());
    }

    public function test_leap_day_year_expiry_does_not_overflow_into_march(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();

        $yearlyPlan = Plan::factory()->create([
            'priceable_id' => $product->product->id,
            'priceable_type' => Product::class,
            'name' => 'Yearly Plan',
            'billing_unit' => 'year',
            'billing_period' => 1,
            'type' => 'recurring',
        ]);

        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $yearlyPlan->id,
            'product_id' => $product->product->id,
            'status' => 'active',
            'expires_at' => '2028-02-29',
            'currency_code' => 'USD',
            'price' => 10.00,
        ]);

        // addYears() would return Mar 1 here
        $this->assertSame('2029-02-28 00:00:00', $service->calculateNextDueDate()->toDateTimeString());
    }

    public function test_mid_month_expiry_is_unchanged(): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();

        $service = Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'active',
            'expires_at' => '2026-03-15',
            'currency_code' => 'USD',
            'price' => 10.00,
        ]);

        $this->assertSame('2026-04-15 00:00:00', $service->calculateNextDueDate()->toDateTimeString());
    }
}

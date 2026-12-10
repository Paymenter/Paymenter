<?php

namespace Tests\Feature;

use App\Models\BillingAgreement;
use App\Models\Gateway;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BillingAgreementOwnerTest extends TestCase
{
    use RefreshDatabase;

    private Gateway $gateway;

    protected function setUp(): void
    {
        parent::setUp();

        $this->gateway = Gateway::forceCreate(['name' => 'Stripe', 'extension' => 'Stripe', 'type' => 'gateway', 'enabled' => true]);
    }

    private function agreementFor(User $user): BillingAgreement
    {
        return BillingAgreement::create([
            'user_id' => $user->id,
            'gateway_id' => $this->gateway->id,
            'name' => 'Visa **** 4242',
            'external_reference' => 'pm_' . $user->id,
        ]);
    }

    private function stripeCustomer(): User
    {
        $user = User::factory()->create();
        $user->properties()->create(['key' => 'stripe_id', 'name' => 'Stripe ID', 'value' => 'cus_test']);

        return $user;
    }

    private function serviceFor(User $user, ?BillingAgreement $agreement, array $attributes = []): Service
    {
        $product = $this->createProduct();

        return Service::factory()->create(array_merge([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => Service::STATUS_ACTIVE,
            'currency_code' => 'USD',
            'price' => 10.00,
            'billing_agreement_id' => $agreement?->id,
        ], $attributes));
    }

    public function test_moving_a_service_to_another_user_drops_the_old_owners_payment_method(): void
    {
        $owner = User::factory()->create();
        $service = $this->serviceFor($owner, $this->agreementFor($owner));

        $service->update(['user_id' => User::factory()->create()->id]);

        $this->assertNull($service->fresh()->billing_agreement_id);
    }

    public function test_a_payment_method_of_the_new_owner_set_in_the_same_save_is_kept(): void
    {
        $owner = User::factory()->create();
        $newOwner = User::factory()->create();
        $service = $this->serviceFor($owner, $this->agreementFor($owner));
        $newAgreement = $this->agreementFor($newOwner);

        $service->update(['user_id' => $newOwner->id, 'billing_agreement_id' => $newAgreement->id]);

        $this->assertSame($newAgreement->id, $service->fresh()->billing_agreement_id);
    }

    public function test_cron_does_not_charge_another_users_payment_method(): void
    {
        config(['settings.cronjob_invoice' => 7]);
        Http::fake();

        $owner = $this->stripeCustomer();
        $service = $this->serviceFor($owner, null, ['expires_at' => now()->addDays(2)]);
        // Written directly, as older data or other code paths can leave it like this
        DB::table('services')->where('id', $service->id)->update(['billing_agreement_id' => $this->agreementFor(User::factory()->create())->id]);

        $this->artisan('app:cron-job')->assertExitCode(0);

        $this->assertDatabaseHas('invoices', ['user_id' => $owner->id, 'status' => 'pending']);
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'api.stripe.com'));
    }

    public function test_cron_charges_the_owners_payment_method(): void
    {
        config(['settings.cronjob_invoice' => 7]);
        Http::fake();

        $owner = $this->stripeCustomer();
        $this->serviceFor($owner, $this->agreementFor($owner), ['expires_at' => now()->addDays(2)]);

        $this->artisan('app:cron-job')->assertExitCode(0);

        Http::assertSent(fn ($request) => str_contains($request->url(), 'api.stripe.com'));
    }
}

<?php

namespace Tests\Feature\Gateways;

use App\Models\BillingAgreement;
use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Gateways\PayPal\PayPal;
use Tests\TestCase;

class PayPalChargeTest extends TestCase
{
    use RefreshDatabase;

    public function test_charging_a_saved_agreement_captures_the_order_and_records_the_payment(): void
    {
        $invoice = $this->createInvoice();

        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'token']),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER1/capture' => Http::response([
                'id' => 'ORDER1',
                'status' => 'COMPLETED',
                'purchase_units' => [[
                    'payments' => [
                        'captures' => [[
                            'id' => 'CAPTURE1',
                            'amount' => ['value' => '10.00', 'currency_code' => 'USD'],
                            'seller_receivable_breakdown' => ['paypal_fee' => ['value' => '0.59']],
                        ]],
                    ],
                ]],
            ]),
            'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'ORDER1', 'status' => 'CREATED']),
        ]);

        $result = $this->gateway()->charge($invoice, 10.00, $this->createBillingAgreement($invoice));

        $this->assertTrue($result);

        Http::assertSent(fn ($request) => str_ends_with($request->url(), '/v2/checkout/orders/ORDER1/capture'));

        $this->assertDatabaseHas('invoice_transactions', [
            'invoice_id' => $invoice->id,
            'transaction_id' => 'CAPTURE1',
            'amount' => 10.00,
        ]);
        $this->assertSame('paid', $invoice->refresh()->status);
    }

    public function test_a_declined_capture_is_not_recorded_as_a_payment(): void
    {
        $invoice = $this->createInvoice();

        Http::fake([
            'api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'token']),
            'api-m.sandbox.paypal.com/v2/checkout/orders/ORDER1/capture' => Http::response([
                'id' => 'ORDER1',
                'status' => 'PAYER_ACTION_REQUIRED',
                'purchase_units' => [[
                    'payments' => ['captures' => []],
                ]],
            ]),
            'api-m.sandbox.paypal.com/v2/checkout/orders' => Http::response(['id' => 'ORDER1', 'status' => 'CREATED']),
        ]);

        $result = $this->gateway()->charge($invoice, 10.00, $this->createBillingAgreement($invoice));

        $this->assertFalse($result);
        $this->assertDatabaseCount('invoice_transactions', 0);
        $this->assertSame('pending', $invoice->refresh()->status);
    }

    private function gateway(): PayPal
    {
        return new PayPal([
            'client_id' => 'client-id',
            'client_secret' => 'client-secret',
            'test_mode' => '1',
        ]);
    }

    private function createInvoice(): Invoice
    {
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

        return $invoice;
    }

    private function createBillingAgreement(Invoice $invoice): BillingAgreement
    {
        $gateway = Gateway::create([
            'name' => 'PayPal',
            'enabled' => true,
            'extension' => 'PayPal',
            'type' => 'gateway',
        ]);

        return BillingAgreement::create([
            'user_id' => $invoice->user_id,
            'gateway_id' => $gateway->id,
            'name' => 'PayPal',
            'external_reference' => 'VAULT1',
            'type' => 'paypal',
        ]);
    }
}

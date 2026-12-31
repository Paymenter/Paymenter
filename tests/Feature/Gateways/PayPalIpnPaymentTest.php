<?php

namespace Tests\Feature\Gateways;

use App\Models\Gateway;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Gateways\PayPal_IPN\PayPal_IPN;
use Tests\TestCase;

class PayPalIpnPaymentTest extends TestCase
{
    use RefreshDatabase;

    public function test_ipn_payment_is_recorded_against_the_ipn_gateway(): void
    {
        Gateway::forceCreate(['name' => 'PayPal', 'extension' => 'PayPal', 'type' => 'gateway', 'enabled' => true]);
        $ipn = Gateway::forceCreate(['name' => 'PayPal IPN', 'extension' => 'PayPal_IPN', 'type' => 'gateway', 'enabled' => true]);
        $invoice = Invoice::factory()->create(['user_id' => User::factory()->create()->id, 'currency_code' => 'USD']);

        Http::fake(['ipnpb.sandbox.paypal.com/*' => Http::response('VERIFIED')]);

        (new PayPal_IPN(['email' => 'merchant@example.com', 'test_mode' => true]))->notify(Request::create('/extensions/paypal_ipn/notify', 'POST', [
            'receiver_email' => 'merchant@example.com',
            'payment_status' => 'Completed',
            'item_number' => $invoice->id,
            'mc_currency' => 'USD',
            'mc_gross' => '10.00',
            'mc_fee' => '0.59',
            'txn_id' => '61E67681CH3238416',
        ]));

        $this->assertSame($ipn->id, $invoice->transactions()->where('transaction_id', '61E67681CH3238416')->value('gateway_id'));
    }
}

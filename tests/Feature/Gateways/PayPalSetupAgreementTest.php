<?php

namespace Tests\Feature\Gateways;

use App\Models\BillingAgreement;
use App\Models\Gateway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Gateways\PayPal\PayPal;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PayPalSetupAgreementTest extends TestCase
{
    use RefreshDatabase;

    private PayPal $paypal;

    protected function setUp(): void
    {
        parent::setUp();

        Gateway::forceCreate(['name' => 'PayPal', 'extension' => 'PayPal', 'type' => 'gateway', 'enabled' => true]);
        $this->paypal = new PayPal(['client_id' => 'id', 'client_secret' => 'secret', 'test_mode' => true]);
        $this->actingAs(User::factory()->create());

        require base_path('extensions/Gateways/PayPal/routes.php');
        app('router')->getRoutes()->refreshNameLookups();

        Http::fake([
            '*/v1/oauth2/token' => Http::response(['access_token' => 'token']),
            '*/v3/vault/setup-tokens' => Http::response(['id' => 'SETUP-OWN', 'links' => [[], ['href' => 'https://www.sandbox.paypal.com/approve']]]),
            '*/v3/vault/payment-tokens' => Http::response(['id' => 'PAYMENT-TOKEN', 'payment_source' => ['paypal' => ['email_address' => 'payer@example.com']]]),
        ]);
    }

    private function returnFromPayPal(string $approvalToken)
    {
        return $this->paypal->setupAgreement(Request::create('/extensions/paypal/setup-agreement', 'GET', ['approval_token_id' => $approvalToken]));
    }

    public function test_the_setup_token_created_in_this_session_is_saved(): void
    {
        $this->paypal->createBillingAgreement(auth()->user());

        $this->returnFromPayPal('SETUP-OWN');

        $this->assertSame('PAYMENT-TOKEN', BillingAgreement::where('user_id', auth()->id())->value('external_reference'));
    }

    public function test_a_setup_token_from_another_session_is_refused(): void
    {
        $this->paypal->createBillingAgreement(auth()->user());

        try {
            $this->returnFromPayPal('SETUP-SOMEONE-ELSE');
            $this->fail('A foreign setup token was accepted.');
        } catch (HttpException $e) {
            $this->assertSame(403, $e->getStatusCode());
        }

        $this->assertSame(0, BillingAgreement::count());
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/v3/vault/payment-tokens'));
    }

    public function test_a_setup_token_is_refused_without_starting_the_setup(): void
    {
        $this->expectException(HttpException::class);

        $this->returnFromPayPal('SETUP-OWN');
    }
}

<?php

namespace Tests\Feature;

use App\Livewire\Client\PaymentMethods;
use App\Livewire\Client\Security;
use App\Models\BillingAgreement;
use App\Models\Gateway;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Js;
use Livewire\Livewire;
use Tests\TestCase;

class ConfirmationDialogEscapingTest extends TestCase
{
    use RefreshDatabase;

    public function test_translation_with_apostrophe_is_encoded_for_javascript(): void
    {
        app()->setLocale('fr');
        app('translator')->addLines([
            'account.two_factor_authentication_disable_description' => "Risque d'affaiblir la sécurité",
        ], 'fr');

        $user = User::factory()->create(['tfa_secret' => 'ABCDEFGHIJKLMNOP']);

        Livewire::actingAs($user)
            ->test(Security::class)
            ->assertSeeHtml('message: ' . Js::from("Risque d'affaiblir la sécurité"));
    }

    public function test_payment_method_name_with_apostrophe_is_encoded_for_javascript(): void
    {
        $user = User::factory()->create();
        $gateway = Gateway::create([
            'name' => 'PayPal',
            'extension' => 'PayPal',
            'type' => 'gateway',
            'enabled' => true,
        ]);
        BillingAgreement::create([
            'user_id' => $user->id,
            'gateway_id' => $gateway->id,
            'name' => "PayPal o'connor@example.com",
            'external_reference' => 'test-reference',
            'type' => 'paypal',
        ]);

        Livewire::actingAs($user)
            ->test(PaymentMethods::class)
            ->assertSeeHtml('message: ' . Js::from(
                __('account.remove_payment_method_confirm', ['name' => "PayPal o'connor@example.com"])
            ));
    }
}

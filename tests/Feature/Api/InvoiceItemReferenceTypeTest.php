<?php

namespace Tests\Feature\Api;

use App\Models\ApiKey;
use App\Models\Credit;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceItemReferenceTypeTest extends TestCase
{
    use RefreshDatabase;

    private function createApiKey(array $permissions): string
    {
        ApiKey::create([
            'name' => 'Reference type test key',
            'permissions' => $permissions,
            'token' => hash('sha256', 'reference-type-test-token'),
            'type' => 'admin',
            'enabled' => true,
        ]);

        return 'reference-type-test-token';
    }

    private function addItem(string $token, Invoice $invoice, string $type, int $id)
    {
        return $this->withToken($token)->postJson('/api/v1/admin/invoice-items', [
            'invoice_id' => $invoice->id,
            'description' => 'Item',
            'price' => 10,
            'quantity' => 1,
            'reference_type' => $type,
            'reference_id' => $id,
        ]);
    }

    public function test_only_known_models_can_be_referenced(): void
    {
        $token = $this->createApiKey(['admin.invoice_items.create']);
        $user = User::factory()->create();
        $invoice = Invoice::factory()->create(['user_id' => $user->id, 'currency_code' => 'USD']);

        $this->addItem($token, $invoice, User::class, $user->id)->assertUnprocessable()->assertJsonValidationErrors('reference_type');
        $this->addItem($token, $invoice, 'Illuminate\Support\Facades\Artisan', 1)->assertUnprocessable()->assertJsonValidationErrors('reference_type');

        $product = $this->createProduct();
        $service = Service::factory()->create([
            'user_id' => $user->id,
            'product_id' => $product->product->id,
            'plan_id' => $product->plan->id,
        ]);
        $this->addItem($token, $invoice, Service::class, $service->id)->assertSuccessful();
        $this->addItem($token, $invoice, Service::class, $service->id + 1000)->assertUnprocessable()->assertJsonValidationErrors('reference_id');
    }

    public function test_credit_items_need_the_credits_permission(): void
    {
        $user = User::factory()->create();
        $invoice = Invoice::factory()->create(['user_id' => $user->id, 'currency_code' => 'USD']);
        $credit = Credit::create(['user_id' => $user->id, 'currency_code' => 'USD', 'amount' => 0]);

        $token = $this->createApiKey(['admin.invoice_items.create']);
        $this->addItem($token, $invoice, Credit::class, $credit->id)->assertUnprocessable()->assertJsonValidationErrors('reference_type');

        ApiKey::query()->update(['permissions' => ['admin.invoice_items.create', 'admin.credits.create']]);
        $this->addItem($token, $invoice, Credit::class, $credit->id)->assertSuccessful();
    }
}

<?php

namespace Tests\Feature\Extensions;

use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Paymenter\Extensions\Servers\CPanel\CPanel;
use Tests\TestCase;

class CPanelCreateAccountTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_failed_createacct_throws_instead_of_reporting_success(): void
    {
        $service = $this->createService();

        Http::fake([
            'api.example.com/json-api/createacct*' => Http::response([
                'metadata' => [
                    'result' => 0,
                    'reason' => 'A DNS entry for the domain already exists.',
                ],
            ]),
        ]);

        try {
            $this->extension()->createServer($service, ['package' => 'default'], ['domain' => 'taken.test']);
            $this->fail('createServer returned without throwing for a rejected account');
        } catch (\Exception $e) {
            $this->assertStringContainsString('DNS entry for the domain already exists', $e->getMessage());
        }

        $this->assertSame(0, $service->properties()->count());
    }

    public function test_a_created_account_stores_the_username(): void
    {
        $service = $this->createService();

        Http::fake([
            'api.example.com/json-api/createacct*' => Http::response([
                'metadata' => ['result' => 1],
            ]),
        ]);

        $this->assertTrue($this->extension()->createServer($service, ['package' => 'default'], ['domain' => 'new.test']));

        $property = $service->properties()->where('key', 'cpanel_username')->first();
        $this->assertNotNull($property);
        $this->assertNotEmpty($property->value);
    }

    private function extension(): CPanel
    {
        return new CPanel([
            'host' => 'https://api.example.com',
            'username' => 'root',
            'apikey' => 'token',
        ]);
    }

    private function createService(): Service
    {
        $user = User::factory()->create();
        $product = $this->createProduct();

        return Service::factory()->create([
            'user_id' => $user->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => Service::STATUS_PENDING,
            'currency_code' => 'USD',
            'price' => 10.00,
        ]);
    }
}

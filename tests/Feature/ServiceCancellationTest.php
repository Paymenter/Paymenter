<?php

namespace Tests\Feature;

use App\Jobs\Server\TerminateJob;
use App\Livewire\Services\Cancel;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceCancellationTest extends TestCase
{
    use RefreshDatabase;

    public function test_immediate_cancellation_restores_stock_when_last_unit_was_sold(): void
    {
        $product = $this->createProduct(['stock' => 1]);
        $service = $this->createService($product);

        // The service took the last unit
        $product->product->decrement('stock', $service->quantity);
        $this->assertEquals(0, $product->product->fresh()->stock);

        $this->cancelImmediately($service);

        $this->assertEquals(Service::STATUS_CANCELLED, $service->fresh()->status);
        $this->assertEquals(1, $product->product->fresh()->stock);
        Queue::assertPushed(TerminateJob::class, fn ($job) => $job->service->id === $service->id);
    }

    public function test_immediate_cancellation_keeps_unlimited_stock(): void
    {
        $product = $this->createProduct(['stock' => null]);
        $service = $this->createService($product);

        $this->cancelImmediately($service);

        $this->assertEquals(Service::STATUS_CANCELLED, $service->fresh()->status);
        $this->assertNull($product->product->fresh()->stock);
    }

    private function createService($product): Service
    {
        return Service::factory()->create([
            'user_id' => User::factory()->create()->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => 'active',
            'price' => 10.00,
            'quantity' => 1,
            'expires_at' => now()->addDays(15),
            'currency_code' => 'USD',
        ]);
    }

    private function cancelImmediately(Service $service): void
    {
        Queue::fake([TerminateJob::class]);

        Livewire::actingAs($service->user)
            ->test(Cancel::class, ['service' => $service])
            ->set('type', 'immediate')
            ->set('reason', 'No longer needed')
            ->call('cancelService')
            ->assertRedirect(route('services.show', $service));
    }
}

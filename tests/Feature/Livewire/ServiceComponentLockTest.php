<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Services\Cancel;
use App\Livewire\Services\Show;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceComponentLockTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_service_of_the_show_component_cannot_be_swapped_from_the_browser(): void
    {
        [$owner, $service, $otherService] = $this->services();

        $this->actingAs($owner);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(Show::class, ['service' => $service])
            ->set('service', $otherService->id);
    }

    public function test_the_service_of_the_cancel_component_cannot_be_swapped_from_the_browser(): void
    {
        [$owner, $service, $otherService] = $this->services();

        $this->actingAs($owner);

        $this->expectException(CannotUpdateLockedPropertyException::class);

        Livewire::test(Cancel::class, ['service' => $service])
            ->set('service', $otherService->id);
    }

    private function services(): array
    {
        $owner = User::factory()->create();
        $stranger = User::factory()->create();
        $product = $this->createProduct();

        $service = Service::factory()->create([
            'user_id' => $owner->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => Service::STATUS_ACTIVE,
            'expires_at' => now()->addMonth(),
            'currency_code' => 'USD',
            'price' => 10.00,
        ]);

        $otherService = Service::factory()->create([
            'user_id' => $stranger->id,
            'plan_id' => $product->plan->id,
            'product_id' => $product->product->id,
            'status' => Service::STATUS_ACTIVE,
            'expires_at' => now()->addMonth(),
            'currency_code' => 'USD',
            'price' => 10.00,
        ]);

        return [$owner, $service, $otherService];
    }
}

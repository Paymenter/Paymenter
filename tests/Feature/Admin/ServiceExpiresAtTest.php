<?php

namespace Tests\Feature\Admin;

use App\Admin\Resources\ServiceResource\Pages\EditService;
use App\Models\Service;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceExpiresAtTest extends TestCase
{
    use RefreshDatabase;

    private function editService(string $planType): Testable
    {
        $admin = User::factory()->create(['role_id' => 1]);
        $this->actingAs($admin);
        Filament::setCurrentPanel('admin');

        $product = $this->createProduct();
        $product->plan->update(['type' => $planType]);

        $service = Service::factory()->create([
            'user_id' => User::factory()->create()->id,
            'product_id' => $product->product->id,
            'plan_id' => $product->plan->id,
            'status' => Service::STATUS_ACTIVE,
            'quantity' => 1,
            'expires_at' => null,
        ]);

        return Livewire::test(EditService::class, ['record' => $service->getRouteKey()])
            ->fillForm(['expires_at' => null])
            ->call('save');
    }

    public function test_expires_at_is_not_required_for_free_plans(): void
    {
        $this->editService('free')->assertHasNoFormErrors();
    }

    public function test_expires_at_is_not_required_for_one_time_plans(): void
    {
        $this->editService('one-time')->assertHasNoFormErrors();
    }

    public function test_expires_at_is_required_for_recurring_plans(): void
    {
        $this->editService('recurring')->assertHasFormErrors(['expires_at' => 'required']);
    }
}

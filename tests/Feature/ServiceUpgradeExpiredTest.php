<?php

namespace Tests\Feature;

use App\Livewire\Services\Upgrade;
use App\Models\Price;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ServiceUpgradeExpiredTest extends TestCase
{
    use RefreshDatabase;

    private $old = null;

    private $new = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->old = $this->createProduct();
        $this->new = $this->createProduct();
        Price::where('plan_id', $this->new->plan->id)->update(['price' => 100.00]);
        $this->old->product->upgrades()->attach($this->new->product->id);
    }

    public function test_service_with_time_left_is_upgradable(): void
    {
        $this->assertTrue($this->createService(now()->addDays(15))->upgradable);
    }

    public function test_overdue_service_is_not_upgradable(): void
    {
        $this->assertFalse($this->createService(now()->subDay())->upgradable);
    }

    public function test_service_due_today_is_not_upgradable(): void
    {
        $this->assertFalse($this->createService(now())->upgradable);
    }

    public function test_upgrade_page_redirects_for_overdue_service(): void
    {
        $service = $this->createService(now()->subDay());

        Livewire::actingAs($service->user)
            ->test(Upgrade::class, ['service' => $service])
            ->assertRedirect(route('services.show', $service));
    }

    public function test_upgrade_is_rejected_when_service_became_overdue(): void
    {
        $service = $this->createService(now()->addDays(15));

        $component = Livewire::actingAs($service->user)
            ->test(Upgrade::class, ['service' => $service])
            ->set('upgrade', $this->new->product->id);

        // The page was opened in time, but the service is overdue once the upgrade is submitted
        Service::where('id', $service->id)->update(['expires_at' => now()->subDay()]);

        $component->call('doUpgrade')
            ->assertRedirect(route('services.show', $service));

        $this->assertEquals(0, ServiceUpgrade::where('service_id', $service->id)->count());
        $this->assertEquals($this->old->product->id, $service->fresh()->product_id);
        $this->assertEquals($this->old->plan->id, $service->fresh()->plan_id);
    }

    private function createService($expiresAt): Service
    {
        return Service::factory()->create([
            'user_id' => User::factory()->create()->id,
            'plan_id' => $this->old->plan->id,
            'product_id' => $this->old->product->id,
            'status' => 'active',
            'price' => 10.00,
            'expires_at' => $expiresAt,
            'currency_code' => 'USD',
        ]);
    }
}

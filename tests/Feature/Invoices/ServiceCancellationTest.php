<?php

namespace Tests\Feature\Invoices;

use App\Enums\AdjustmentNoteType;
use App\Helpers\ExtensionHelper;
use App\Livewire\Services\Cancel;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use App\Providers\SettingsProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class ServiceCancellationTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith([null], 'unpaid order')]
    #[TestWith(['credit'], 'credit note')]
    #[TestWith(['payment'], 'partial payment')]
    public function test_cancellation_reissues_only_unadjusted_unpaid_order_items(?string $kind): void
    {
        $user = User::factory()->create();
        $product = $this->createProduct();
        $services = Service::factory()->count(2)->create([
            'user_id' => $user->id,
            'product_id' => $product->product->id,
            'plan_id' => $product->plan->id,
            'status' => Service::STATUS_PENDING,
            'expires_at' => null,
        ]);
        $invoice = Invoice::factory()->create(['user_id' => $user->id, 'status' => Invoice::STATUS_PENDING, 'due_at' => now()->addWeek()]);
        foreach ([$services[0], $services[0], $services[1]] as $service) {
            $invoice->items()->create(['reference_type' => Service::class, 'reference_id' => $service->id, 'price' => 10, 'quantity' => $service->is($services[0]) ? 1 : 2, 'description' => 'Service']);
        }

        if ($kind === 'credit') {
            $invoice->adjustmentNotes()->create(['type' => AdjustmentNoteType::Credit->value, 'amount' => -10, 'description' => 'Partial credit']);
        } elseif ($kind === 'payment') {
            ExtensionHelper::addPayment($invoice->id, null, 5);
        }
        $items = $invoice->items()->get()->map->getAttributes()->all();

        SettingsProvider::getSettings(true);
        Livewire::actingAs($user)->test(Cancel::class, ['service' => $services[0]])
            ->set('reason', 'No longer needed')->call('cancelService')->assertHasNoErrors();

        $this->assertSame(Invoice::STATUS_CANCELLED, $invoice->fresh()->status);
        $this->assertEquals($items, $invoice->items()->get()->map->getAttributes()->all());
        if ($kind !== null) {
            $this->assertSame(1, $user->invoices()->count());

            return;
        }

        $replacements = $user->invoices()->where('status', Invoice::STATUS_PENDING)->get();
        $this->assertCount(1, $replacements);
        $replacement = $replacements->first();
        $this->assertEquals($invoice->only(['currency_code', 'due_at']), $replacement->only(['currency_code', 'due_at']));
        $this->assertSame(20.0, $replacement->total);
        $this->assertEquals($services[1]->id, $replacement->items->sole()->reference_id);

        ExtensionHelper::addPayment($replacement->id, null, 20);
        $this->assertSame(Invoice::STATUS_PAID, $replacement->fresh()->status);
        $this->assertSame(Service::STATUS_CANCELLED, $services[0]->fresh()->status);
        $this->assertSame(Service::STATUS_ACTIVE, $services[1]->fresh()->status);
    }
}

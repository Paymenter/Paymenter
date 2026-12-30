<?php

namespace Tests\Feature;

use App\Helpers\ExtensionHelper;
use App\Jobs\Server\SuspendJob;
use App\Jobs\Server\TerminateJob;
use App\Livewire\Services\Cancel;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceCancellation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class EndOfPeriodCancellationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'settings.cronjob_invoice' => 7,
            'settings.cronjob_order_suspend' => 2,
            'settings.cronjob_order_terminate' => 14,
        ]);
        $this->travelTo('2026-03-10 12:00:00');

        // Only these two: the cancellation listener is queued as well and has to run
        Queue::fake([SuspendJob::class, TerminateJob::class]);
    }

    #[TestWith(['active', '2026-03-10 11:00:00'], 'just ended')]
    #[TestWith(['active', '2026-03-07 12:00:00'], 'past the suspension limit')]
    #[TestWith(['suspended', '2026-03-07 12:00:00'], 'already suspended')]
    public function test_service_is_ended_and_not_suspended_once_the_period_is_over(string $status, string $expiresAt): void
    {
        $service = $this->createService($expiresAt, ['status' => $status, 'quantity' => 2], ['stock' => 5]);
        $this->cancelAtEndOfPeriod($service);
        $unpaid = $this->createService('2026-03-07 12:00:00');

        $this->runCron();
        $this->runCron();

        $this->assertSame('cancelled', $service->fresh()->status);
        $this->assertEquals(7, $service->product->fresh()->stock);
        Queue::assertPushed(TerminateJob::class, 1);
        Queue::assertPushed(TerminateJob::class, fn ($job) => $job->service->is($service));

        // An overdue service that was not cancelled is still suspended first
        $this->assertSame('suspended', $unpaid->fresh()->status);
        Queue::assertPushed(SuspendJob::class, 1);
        Queue::assertPushed(SuspendJob::class, fn ($job) => $job->service->is($unpaid));
    }

    public function test_service_keeps_running_until_the_period_is_over(): void
    {
        $service = $this->createService('2026-03-15 12:00:00');
        $this->cancelAtEndOfPeriod($service);

        foreach (['2026-03-10 12:00:00', '2026-03-15 11:59:59', '2026-03-15 12:00:00'] as $time) {
            $this->travelTo($time);
            $this->runCron();
            $this->assertSame('active', $service->fresh()->status, $time);
        }
        Queue::assertNothingPushed();

        $this->travelTo('2026-03-15 12:00:01');
        $this->runCron();
        $this->assertSame('cancelled', $service->fresh()->status);
    }

    public function test_only_due_services_with_a_cancellation_are_ended(): void
    {
        $due = $this->createService('2026-03-10 11:00:00');
        $this->cancelAtEndOfPeriod($due);

        $withdrawn = $this->createService('2026-03-10 11:00:00');
        $this->cancelAtEndOfPeriod($withdrawn);
        $withdrawn->cancellation()->first()->delete();

        $held = $this->createService('2026-03-10 11:00:00', ['suspend_hold_until' => '2026-03-20']);
        $this->cancelAtEndOfPeriod($held);

        $withoutEnd = $this->createService(null);
        ServiceCancellation::withoutEvents(fn () => $this->cancelAtEndOfPeriod($withoutEnd));

        $this->runCron();

        $this->assertSame('cancelled', $due->fresh()->status);
        $this->assertSame('active', $withdrawn->fresh()->status);
        $this->assertSame('active', $held->fresh()->status);
        $this->assertSame('active', $withoutEnd->fresh()->status);
        Queue::assertPushed(TerminateJob::class, 1);

        // Without the cancellation the service is billed again
        $this->assertSame(0, $due->invoices()->count());
        $this->assertSame('pending', $withdrawn->invoices()->sole()->status);

        $this->travelTo('2026-03-21 12:00:00');
        $this->runCron();
        $this->assertSame('cancelled', $held->fresh()->status);
    }

    public function test_renewal_paid_before_the_cancellation_is_kept(): void
    {
        $service = $this->createService('2026-03-15 00:00:00');
        $invoice = $this->createInvoice([$service]);
        ExtensionHelper::addPayment($invoice->id, null, 10);
        $this->assertSame('2026-04-15', $service->fresh()->expires_at->toDateString());

        $this->cancelAtEndOfPeriod($service->fresh());

        $this->travelTo('2026-04-14 12:00:00');
        $this->runCron();
        $this->assertSame('active', $service->fresh()->status);
        Queue::assertNothingPushed();

        $this->travelTo('2026-04-15 12:00:00');
        $this->runCron();
        $this->assertSame('cancelled', $service->fresh()->status);
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function test_open_renewal_invoice_is_cancelled_with_the_service(): void
    {
        $service = $this->createService('2026-03-15 00:00:00');
        // Two items for the same service: one invoice, one credit note
        $invoice = $this->createInvoice([$service, $service]);
        ExtensionHelper::addFailedPayment($invoice->id, null, 20);
        $otherInvoice = $this->createInvoice([$this->createService('2026-03-15 00:00:00', ['user_id' => $service->user_id])]);

        Livewire::actingAs($service->user)
            ->test(Cancel::class, ['service' => $service])
            ->set('reason', 'No longer needed')
            ->call('cancelService')
            ->assertHasNoErrors();

        $this->assertSame('cancelled', $invoice->fresh()->status);
        $this->assertSame(1, $invoice->adjustmentNotes()->count());
        $this->assertSame('pending', $otherInvoice->fresh()->status);
        $this->assertSame('active', $service->fresh()->status);
        Queue::assertNothingPushed();
    }

    public function test_renewal_invoice_left_open_by_an_older_cancellation_is_cancelled_by_the_cron_job(): void
    {
        $service = $this->createService('2026-03-10 11:00:00');
        $invoice = $this->createInvoice([$service]);
        ServiceCancellation::withoutEvents(fn () => $this->cancelAtEndOfPeriod($service));

        $this->runCron();

        $this->assertSame('cancelled', $invoice->fresh()->status);
        $this->assertSame('cancelled', $service->fresh()->status);
    }

    #[TestWith([true], 'payment still processing')]
    #[TestWith([false], 'part of it paid')]
    public function test_renewal_invoice_with_a_payment_keeps_the_service(bool $processing): void
    {
        $service = $this->createService('2026-03-15 00:00:00');
        $invoice = $this->createInvoice([$service]);
        $processing
            ? ExtensionHelper::addProcessingPayment($invoice->id, null, 10, transactionId: 'renewal')
            : ExtensionHelper::addPayment($invoice->id, null, 4, transactionId: 'part');

        $this->cancelAtEndOfPeriod($service);
        $this->assertSame('pending', $invoice->fresh()->status);

        $this->travelTo('2026-03-15 12:00:00');
        $this->runCron();
        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame('pending', $invoice->fresh()->status);
        Queue::assertNothingPushed();

        // The rest arrives: the paid month is delivered, and the service ends after it
        ExtensionHelper::addPayment($invoice->id, null, $processing ? 10 : 6, transactionId: 'renewal');
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame('2026-04-15', $service->fresh()->expires_at->toDateString());

        $this->travelTo('2026-04-14 12:00:00');
        $this->runCron();
        $this->assertSame('active', $service->fresh()->status);

        $this->travelTo('2026-04-15 12:00:00');
        $this->runCron();
        $this->assertSame('cancelled', $service->fresh()->status);
    }

    public function test_invoice_shared_with_another_service_stays_payable(): void
    {
        $service = $this->createService('2026-03-15 00:00:00');
        $shared = $this->createInvoice([$service, $this->createService('2026-03-15 00:00:00', ['user_id' => $service->user_id])]);
        $own = $this->createInvoice([$service]);

        $this->cancelAtEndOfPeriod($service);

        $this->assertSame('cancelled', $own->fresh()->status);
        $this->assertSame('pending', $shared->fresh()->status);
    }

    private function createService(?string $expiresAt, array $attributes = [], array $product = []): Service
    {
        $product = $this->createProduct($product);

        return Service::factory()->create(array_merge([
            'user_id' => $attributes['user_id'] ?? User::factory()->create()->id,
            'product_id' => $product->product->id,
            'plan_id' => $product->plan->id,
            'status' => 'active',
            'expires_at' => $expiresAt,
            'price' => 10,
            'quantity' => 1,
        ], $attributes));
    }

    private function createInvoice(array $services): Invoice
    {
        $invoice = Invoice::factory()->create(['user_id' => $services[0]->user_id, 'status' => 'pending', 'due_at' => now()->addDays(5)]);
        foreach ($services as $service) {
            $invoice->items()->create([
                'reference_type' => Service::class,
                'reference_id' => $service->id,
                'description' => 'Renewal',
                'quantity' => 1,
                'price' => 10,
            ]);
        }

        return $invoice;
    }

    private function cancelAtEndOfPeriod(Service $service): void
    {
        ServiceCancellation::create(['service_id' => $service->id, 'type' => 'end_of_period', 'reason' => 'No longer needed']);
    }

    private function runCron(): void
    {
        $this->artisan('app:cron-job')->assertExitCode(0);
    }
}

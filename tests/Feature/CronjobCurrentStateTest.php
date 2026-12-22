<?php

namespace Tests\Feature;

use App\Enums\InvoiceTransactionStatus;
use App\Jobs\Server\SuspendJob;
use App\Jobs\Server\TerminateJob;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\ServiceUpgrade;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CronjobCurrentStateTest extends TestCase
{
    private bool $candidateReadFired = false;

    protected function setUp(): void
    {
        parent::setUp();

        // No wrapping test transaction: payments must really commit.
        RefreshDatabaseState::$migrated = false;
        $this->artisan('migrate:fresh', ['--seed' => true])->assertExitCode(0);

        $this->freezeTime();
        config([
            'settings.cronjob_invoice' => 7,
            'settings.cronjob_order_cancel' => 7,
            'settings.cronjob_order_suspend' => 2,
            'settings.cronjob_order_terminate' => 14,
        ]);
        Queue::fake();
    }

    public function test_payment_committed_after_renewal_candidate_read_prevents_duplicate_invoice(): void
    {
        $service = $this->createService('active', 2);
        $nextDueDate = $service->calculateNextDueDate()->toDateString();

        $this->afterCandidateRead('services', 'active', fn () => $this->pay($this->createInvoice($service)->id));

        $this->artisan('app:cron-job')->assertExitCode(0);

        $this->assertTrue($this->candidateReadFired);
        $this->assertSame(1, $service->invoices()->count());
        $this->assertSame($nextDueDate, $service->fresh()->expires_at->toDateString());
        $this->assertPaidWithoutNote($service->invoices()->sole());
        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame(10, $service->product->fresh()->stock);
        $this->assertNoServiceJobs();
    }

    public static function serviceEffects(): array
    {
        return [
            'cancel unpaid order' => ['pending', null, 'pending'],
            'suspend overdue service' => ['active', -3, 'suspend_hold_until'],
            'terminate overdue service' => ['suspended', -15, 'suspended'],
            'cancel unpaid order after independent commit' => ['pending', null, 'pending', true],
        ];
    }

    #[DataProvider('serviceEffects')]
    public function test_payment_after_candidate_read_prevents_service_effect(string $status, ?int $days, string $marker, bool $independent = false): void
    {
        if ($independent && DB::getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite does not support concurrent writes during a read transaction.');
        }

        $service = $this->createService($status, $days);
        $invoice = $this->createInvoice($service);
        $nextDueDate = $service->calculateNextDueDate()->toDateString();

        $this->afterCandidateRead('services', $marker, fn () => $independent
            ? $this->payOnAnotherConnection($invoice->id)
            : $this->pay($invoice->id));

        $this->artisan('app:cron-job')->assertExitCode(0);

        $this->assertTrue($this->candidateReadFired);
        $this->assertSame('active', $service->fresh()->status);
        $this->assertSame($nextDueDate, $service->fresh()->expires_at->toDateString());
        $this->assertSame(10, $service->product->fresh()->stock);
        $this->assertPaidWithoutNote($invoice);
        $this->assertNoServiceJobs();
    }

    public static function upgradeEffects(): array
    {
        return ['expired upgrade' => [-1], 'upgrade repricing' => [15]];
    }

    #[DataProvider('upgradeEffects')]
    public function test_payment_committed_after_upgrade_read_prevents_upgrade_effect(int $days): void
    {
        $service = $this->createService('active', $days);
        $invoice = $this->createInvoice($service);
        $target = $this->createProduct(['stock' => 10]);
        $upgrade = ServiceUpgrade::create([
            'service_id' => $service->id,
            'product_id' => $target->product->id,
            'plan_id' => $target->plan->id,
            'invoice_id' => $invoice->id,
        ]);

        $invoice->items()->first()->update([
            'reference_type' => ServiceUpgrade::class,
            'reference_id' => $upgrade->id,
        ]);

        config(['settings.cronjob_invoice' => -30]);
        $this->afterCandidateRead('service_upgrades', 'pending', fn () => $this->pay($invoice->id));

        $this->artisan('app:cron-job')->assertExitCode(0);

        $this->assertTrue($this->candidateReadFired);
        $this->assertSame('completed', $upgrade->fresh()->status);
        $this->assertSame('active', $service->fresh()->status);
        $this->assertEquals($target->product->id, $service->fresh()->product_id);
        $this->assertSame(9, $target->product->fresh()->stock);
        $this->assertPaidWithoutNote($invoice);
        $this->assertNoServiceJobs();
    }

    private function createService(string $status, ?int $days): Service
    {
        $product = $this->createProduct(['stock' => 10]);

        return Service::factory()->create([
            'user_id' => User::factory()->create()->id,
            'product_id' => $product->product->id,
            'plan_id' => $product->plan->id,
            'status' => $status,
            'expires_at' => $days === null ? null : now()->addDays($days),
            'created_at' => now()->subDays(8),
            'price' => 10,
        ]);
    }

    private function createInvoice(Service $service): Invoice
    {
        $invoice = Invoice::factory()->create([
            'user_id' => $service->user_id,
            'status' => 'pending',
            'due_at' => now(),
        ]);
        $invoice->items()->create([
            'reference_type' => Service::class,
            'reference_id' => $service->id,
            'description' => 'Service',
            'quantity' => 1,
            'price' => 10,
        ]);

        return $invoice;
    }

    private function pay(int $invoiceId): void
    {
        // Same relation create used by the admin TransactionsRelationManager.
        DB::transaction(function () use ($invoiceId) {
            Invoice::findOrFail($invoiceId)->transactions()->create([
                'amount' => 10,
                'status' => InvoiceTransactionStatus::Succeeded,
            ]);
        });
    }

    private function payOnAnotherConnection(int $invoiceId): void
    {
        $connection = DB::getDefaultConnection();
        config(['database.connections.writer' => config('database.connections.' . $connection)]);
        DB::setDefaultConnection('writer');
        try {
            $this->pay($invoiceId);
        } finally {
            DB::setDefaultConnection($connection);
            DB::purge('writer');
        }
    }

    private function assertNoServiceJobs(): void
    {
        Queue::assertNotPushed(SuspendJob::class);
        Queue::assertNotPushed(TerminateJob::class);
    }

    private function assertPaidWithoutNote(Invoice $invoice): void
    {
        $this->assertSame('paid', $invoice->fresh()->status);
        $this->assertSame(0, $invoice->adjustmentNotes()->count());
        $this->assertEquals(10, $invoice->fresh()->total);
    }

    private function afterCandidateRead(string $table, string $marker, callable $write): void
    {
        $connection = DB::getDefaultConnection();
        DB::listen(function (QueryExecuted $query) use ($table, $marker, $write, $connection) {
            $sql = str_replace(['`', '"'], '', $query->sql);
            if ($this->candidateReadFired || $query->connectionName !== $connection || !str_starts_with($sql, "select * from {$table} ") ||
                (!str_contains($sql, $marker) && !in_array($marker, $query->bindings, true))) {
                return;
            }

            // QueryExecuted fires after the candidate SELECT, but before its results are acted on.
            $this->candidateReadFired = true;
            $write();
        });
    }
}

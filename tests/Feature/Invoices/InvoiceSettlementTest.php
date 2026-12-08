<?php

namespace Tests\Feature\Invoices;

use App\Enums\InvoiceTransactionStatus;
use App\Events\Invoice\Paid;
use App\Helpers\ExtensionHelper;
use App\Models\Invoice;
use App\Models\Service;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class InvoiceSettlementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Independent payment commits cannot run inside RefreshDatabase's test transaction.
        $this->artisan('migrate:fresh', ['--seed' => true])->assertSuccessful();
        RefreshDatabaseState::$migrated = false;
    }

    public function test_two_payments_do_not_renew_a_service_twice(): void
    {
        $product = $this->createProduct();
        $service = Service::factory()->create([
            'user_id' => User::factory()->create()->id,
            'status' => Service::STATUS_ACTIVE,
            'product_id' => $product->product->id,
            'plan_id' => $product->plan->id,
            'expires_at' => now()->addMonth(),
        ]);
        $invoice = Invoice::factory()->create([
            'user_id' => $service->user_id,
            'currency_code' => $service->currency_code,
            'status' => Invoice::STATUS_PENDING,
        ]);
        $invoice->items()->create([
            'reference_type' => Service::class,
            'reference_id' => $service->id,
            'description' => 'Service renewal',
            'quantity' => 1,
            'price' => 100,
        ]);
        $expectedExpiry = $service->calculateNextDueDate();
        $paidEvents = 0;
        Event::listen(Paid::class, function () use (&$paidEvents) {
            $paidEvents++;
        });

        $otherPaymentRecorded = false;
        $recordOtherPayment = function () use ($invoice, &$otherPaymentRecorded) {
            $otherPaymentRecorded = true;
            $this->onOtherConnection(fn () => ExtensionHelper::addPayment($invoice->id, null, 100));
        };

        $connection = DB::getDefaultConnection();
        DB::listen(function (QueryExecuted $query) use ($connection, $recordOtherPayment, &$otherPaymentRecorded) {
            // Interleave the other payment only if the invoice read is not protected.
            $sql = str_replace(['"', '`'], '', $query->sql);
            $locked = str_ends_with($sql, 'for update')
                || ($query->connection->getDriverName() === 'sqlite' && $query->connection->transactionLevel() > 0);

            if (!$otherPaymentRecorded && $query->connectionName === $connection && !$locked
                && str_starts_with($sql, 'select * from invoices where invoices.id = ')) {
                $recordOtherPayment();
            }
        });

        $invoice->transactions()->create([
            'amount' => 100,
            'status' => InvoiceTransactionStatus::Succeeded,
        ]);

        // If the read is protected by a transaction, the other payment can finish after it commits.
        if (!$otherPaymentRecorded) {
            $recordOtherPayment();
        }

        $this->assertSame(2, $invoice->transactions()->count());
        $this->assertSame(Invoice::STATUS_PAID, $invoice->fresh()->status);
        $this->assertEquals(
            ['paidEvents' => 1, 'expiresAt' => $expectedExpiry],
            ['paidEvents' => $paidEvents, 'expiresAt' => $service->fresh()->expires_at],
        );
    }

    private function onOtherConnection(callable $callback): void
    {
        // SQLite can interleave the two calls on the same connection when neither has an open transaction.
        if (DB::connection()->getDriverName() === 'sqlite') {
            $callback();

            return;
        }

        $connection = DB::getDefaultConnection();
        config(['database.connections.other' => config('database.connections.' . $connection)]);
        DB::setDefaultConnection('other');
        try {
            $callback();
        } finally {
            DB::setDefaultConnection($connection);
            DB::purge('other');
        }
    }
}

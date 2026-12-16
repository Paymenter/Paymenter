<?php

namespace Tests\Feature\Admin;

use App\Admin\Widgets\Overview;
use App\Admin\Widgets\Revenue;
use App\Helpers\ExtensionHelper;
use App\Models\Currency;
use App\Models\Invoice;
use App\Models\InvoiceTransaction;
use App\Models\Order;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardRevenueTest extends TestCase
{
    use RefreshDatabase;

    private const HIDDEN_FILTER_BUTTON = '/fi-dropdown-trigger[^>]*>\s*<button[^>]*\shidden\b/';

    private function paidInvoice(float $amount, float $fee, string $transactionId, string $currency = 'USD'): Invoice
    {
        $user = User::factory()->create();
        $invoice = Invoice::factory()->create(['user_id' => $user->id, 'status' => 'pending', 'currency_code' => $currency]);
        $invoice->items()->create([
            'description' => 'Test Item',
            'quantity' => 1,
            'price' => $amount,
        ]);

        ExtensionHelper::addPayment($invoice->id, null, $amount, $fee, $transactionId);

        return $invoice->fresh();
    }

    private function createCurrency(string $code, string $prefix, string $format): void
    {
        Currency::create(['code' => $code, 'name' => $code, 'prefix' => $prefix, 'suffix' => '', 'format' => $format]);
    }

    private function overviewStats(): array
    {
        $widget = new Overview;
        $widget->period = 'month';

        return (fn () => $this->getStats())->call($widget);
    }

    private function overviewRevenueStat(): Stat
    {
        return $this->overviewStats()[0];
    }

    /**
     * The value of every revenue stat, by label.
     */
    private function overviewRevenues(): array
    {
        return collect($this->overviewStats())
            ->filter(fn (Stat $stat) => str_starts_with($stat->getLabel(), 'Revenue'))
            ->mapWithKeys(fn (Stat $stat) => [$stat->getLabel() => $stat->getValue()])
            ->all();
    }

    private function overviewRevenue(): float
    {
        return (float) $this->overviewRevenueStat()->getValue();
    }

    private function chartTotals(?string $currency = null): array
    {
        $widget = new Revenue;
        $widget->filter = 'month';

        if ($currency) {
            $widget->filters = ['currency' => $currency];
        }

        $datasets = (fn () => $this->getData())->call($widget)['datasets'];

        return [
            'revenue' => round(array_sum($datasets[0]['data']), 2),
            'net' => round(array_sum($datasets[1]['data']), 2),
        ];
    }

    public function test_dashboard_revenue_without_refunds(): void
    {
        $this->paidInvoice(100, 3, 'txn_full');

        $this->assertEquals(100, $this->overviewRevenue());
        $this->assertEquals(['revenue' => 100.0, 'net' => 97.0], $this->chartTotals());
    }

    public function test_dashboard_revenue_leaves_out_refunded_amounts(): void
    {
        $invoice = $this->paidInvoice(100, 3, 'txn_partial');
        ExtensionHelper::refundLocally($invoice->transactions()->first(), 40);

        $this->paidInvoice(50, 1, 'txn_refunded');
        $refunded = Invoice::latest('id')->first()->transactions()->first();
        ExtensionHelper::refundLocally($refunded, 50);

        // 60 kept from the first payment, nothing from the second; the gateway fees stay paid
        $this->assertEquals(60, $this->overviewRevenue());
        $this->assertEquals(['revenue' => 60.0, 'net' => 56.0], $this->chartTotals());
    }

    public function test_dashboard_revenue_change_leaves_out_refunds_of_the_previous_period(): void
    {
        $previous = $this->paidInvoice(100, 0, 'txn_previous')->transactions()->first();
        InvoiceTransaction::whereKey($previous->id)->update(['created_at' => now()->subDays(45)]);
        ExtensionHelper::refundLocally($previous->fresh(), 50);

        $this->paidInvoice(50, 0, 'txn_current');

        // 50 kept in each period
        $this->assertEquals(50, $this->overviewRevenue());
        $this->assertStringStartsWith('Increased by 0.00%', $this->overviewRevenueStat()->getDescription());
    }

    public function test_dashboard_revenue_is_kept_apart_per_currency(): void
    {
        $this->createCurrency('MXN', 'MX$', '1.000,00');
        $this->paidInvoice(10, 1, 'txn_usd');
        $this->paidInvoice(200, 4, 'txn_mxn', 'MXN');

        // Not 210 and 205
        $this->assertSame(['Revenue (USD)' => '$10.00', 'Revenue (MXN)' => 'MX$200,00'], $this->overviewRevenues());
        $this->assertEquals(['revenue' => 10.0, 'net' => 9.0], $this->chartTotals('USD'));
        $this->assertEquals(['revenue' => 200.0, 'net' => 196.0], $this->chartTotals('MXN'));
    }

    public function test_dashboard_revenue_per_currency_leaves_out_refunded_amounts(): void
    {
        $this->createCurrency('MXN', 'MX$', '1,000.00');
        ExtensionHelper::refundLocally($this->paidInvoice(100, 3, 'txn_usd')->transactions()->first(), 40);
        ExtensionHelper::refundLocally($this->paidInvoice(2000, 50, 'txn_mxn', 'MXN')->transactions()->first(), 500);

        $this->assertSame(['Revenue (USD)' => '$60.00', 'Revenue (MXN)' => 'MX$1,500.00'], $this->overviewRevenues());
        $this->assertEquals(['revenue' => 60.0, 'net' => 57.0], $this->chartTotals('USD'));
        $this->assertEquals(['revenue' => 1500.0, 'net' => 1450.0], $this->chartTotals('MXN'));
    }

    public function test_dashboard_revenue_change_compares_each_currency_with_itself(): void
    {
        $this->createCurrency('MXN', 'MX$', '1,000.00');
        $this->createCurrency('EUR', '€', '1,000.00');
        $this->paidInvoice(40, 0, 'txn_usd_previous');
        $this->paidInvoice(400, 0, 'txn_mxn_previous', 'MXN');
        $this->paidInvoice(30, 0, 'txn_eur_previous', 'EUR');
        InvoiceTransaction::query()->update(['created_at' => now()->subDays(45)]);

        $this->paidInvoice(50, 0, 'txn_usd_current');
        $this->paidInvoice(100, 0, 'txn_mxn_current', 'MXN');

        [$usd, $eur, $mxn] = $this->overviewStats();

        // USD 40 to 50, EUR 30 to 0, MXN 400 to 100
        $this->assertSame(['Revenue (USD)' => '$50.00', 'Revenue (EUR)' => '€0.00', 'Revenue (MXN)' => 'MX$100.00'], $this->overviewRevenues());
        $this->assertStringStartsWith('Increased by 25.00%', $usd->getDescription());
        $this->assertStringStartsWith('Decreased by 100.00%', $eur->getDescription());
        $this->assertStringStartsWith('Decreased by 75.00%', $mxn->getDescription());
    }

    public function test_dashboard_revenue_in_one_currency_is_shown_without_the_currency(): void
    {
        // Neither a currency without payments nor one only used to pay with credit splits the figures
        $this->createCurrency('MXN', 'MX$', '1,000.00');
        $this->createCurrency('EUR', '€', '1,000.00');
        $this->paidInvoice(200, 4, 'txn_mxn', 'MXN');
        $this->paidInvoice(30, 0, 'txn_eur', 'EUR')->transactions()->update(['is_credit_transaction' => true]);

        $this->assertEquals(['Revenue' => 200], $this->overviewRevenues());
        $this->assertEquals(['revenue' => 200.0, 'net' => 196.0], $this->chartTotals());
    }

    public function test_revenue_chart_has_no_currency_filter_with_one_currency(): void
    {
        $this->createCurrency('MXN', 'MX$', '1,000.00');
        $this->paidInvoice(200, 4, 'txn_mxn', 'MXN');

        $this->actingAs(User::factory()->create(['role_id' => 1]));
        Filament::setCurrentPanel('admin');
        $html = Livewire::test(Revenue::class)->assertDontSee('(MXN)')->html();
        $this->assertMatchesRegularExpression(self::HIDDEN_FILTER_BUTTON, $html);
    }

    public function test_dashboard_revenue_without_payments(): void
    {
        $this->assertEquals(['Revenue' => 0], $this->overviewRevenues());
        $this->assertStringStartsWith('Increased by 0.00%', $this->overviewRevenueStat()->getDescription());
        $this->assertEquals(['revenue' => 0.0, 'net' => 0.0], $this->chartTotals());
    }

    public function test_revenue_chart_starts_at_the_default_currency_and_can_be_switched(): void
    {
        config(['settings.default_currency' => 'USD']);
        $this->createCurrency('MXN', 'MX$', '1,000.00');
        $this->createCurrency('EUR', '€', '1,000.00');
        $this->paidInvoice(30, 2, 'txn_eur', 'EUR');
        $this->paidInvoice(200, 4, 'txn_mxn', 'MXN');
        $this->paidInvoice(10, 1, 'txn_usd');

        foreach (['USD', 'MXN', 'MXN'] as $currency) {
            Order::create(['user_id' => User::factory()->create()->id, 'currency_code' => $currency]);
        }

        $this->actingAs(User::factory()->create(['role_id' => 1]));
        Filament::setCurrentPanel('admin');

        $totals = fn (array $data) => array_map(fn (array $dataset) => (float) array_sum($dataset['data']), $data['datasets']);

        // Revenue, net revenue and new orders
        $widget = Livewire::test(Revenue::class)
            ->assertSet('filters.currency', 'USD')
            ->assertSee('Revenue (USD)');
        $this->assertDoesNotMatchRegularExpression(self::HIDDEN_FILTER_BUTTON, $widget->html());
        $this->assertSame([10.0, 9.0, 1.0], $totals((fn () => $this->getData())->call($widget->instance())));

        $widget->set('filters.currency', 'MXN')
            ->assertSee('Revenue (MXN)')
            ->assertDispatched('updateChartData', fn (string $event, array $params) => $totals($params['data']) === [200.0, 196.0, 2.0]);

        // Anything else falls back to the default currency
        $this->assertEquals(['revenue' => 10.0, 'net' => 9.0], $this->chartTotals('XXX'));

        // Without payments in the default currency the chart starts at the first currency that has them
        config(['settings.default_currency' => 'GBP']);
        $this->assertEquals(['revenue' => 30.0, 'net' => 28.0], $this->chartTotals());
    }
}

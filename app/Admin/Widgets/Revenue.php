<?php

namespace App\Admin\Widgets;

use App\Enums\DashboardPeriod;
use App\Models\InvoiceTransaction;
use App\Models\Order;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Schemas\Schema;
use Filament\Support\RawJs;
use Filament\Widgets\ChartWidget;
use Filament\Widgets\ChartWidget\Concerns\HasFiltersForm;
use Flowframe\Trend\Trend;
use Flowframe\Trend\TrendValue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class Revenue extends ChartWidget
{
    use HasFiltersForm {
        getFiltersTriggerAction as baseFiltersTriggerAction;
    }

    protected ?string $heading = 'Revenue';

    public ?string $filter = 'month';

    protected ?string $pollingInterval = null;

    protected function getFilters(): ?array
    {
        return DashboardPeriod::options();
    }

    /**
     * Let the overview stats follow the period chosen here.
     */
    public function updatedFilter(): void
    {
        $this->dispatch('dashboard-period-updated', period: $this->filter);
    }

    public function getHeading(): string
    {
        $currency = $this->currency();

        return $currency ? "{$this->heading} ($currency)" : $this->heading;
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('currency')
                ->label(__('account.input.currency'))
                ->options($this->currencies()->combine($this->currencies()))
                ->default($this->currency())
                ->selectablePlaceholder(false),
        ]);
    }

    public function getFiltersTriggerAction(): Action
    {
        // Filament renders the button of a hidden action too, so it is hidden in the theme
        return $this->baseFiltersTriggerAction()->extraAttributes(['hidden' => $this->currency() === null]);
    }

    /**
     * @return Collection<int, string>
     */
    private function currencies(): Collection
    {
        return once(fn () => InvoiceTransaction::revenueCurrencies());
    }

    /**
     * The currency to show, or null when there are no different currencies to keep apart.
     */
    private function currency(): ?string
    {
        if ($this->currencies()->count() < 2) {
            return null;
        }

        $selected = $this->filters['currency'] ?? null;

        return $this->currencies()->contains($selected) ? $selected : $this->currencies()->first();
    }

    protected function getData(): array
    {
        $currency = $this->currency();

        $period = DashboardPeriod::fromValue($this->filter);

        $start = $period->start();

        $end = now();

        $interval = $period->interval();

        // Refunded money is not revenue
        $revenue = Trend::query(InvoiceTransaction::query()->revenue($currency))
            ->between(
                start: $start,
                end: $end,
            )
            ->interval($interval)
            ->sum('amount - refunded_amount');

        $netRevenue = Trend::query(InvoiceTransaction::query()->revenue($currency))
            ->between(
                start: $start,
                end: $end,
            )
            ->interval($interval)
            ->sum('amount - refunded_amount - COALESCE(fee, 0)');

        $newOrders = Trend::query(Order::query()->when($currency, fn (Builder $query) => $query->where('currency_code', $currency)))
            ->between(
                start: $start,
                end: $end,
            )
            ->interval($interval)
            ->count();

        return [
            'datasets' => [
                [
                    'label' => 'Revenue',
                    'data' => $revenue->map(fn (TrendValue $value) => $value->aggregate)->toArray(),
                    'backgroundColor' => '#3490dc',
                    'borderColor' => '#3490dc',
                ],
                [
                    'label' => 'Net Revenue',
                    'data' => $netRevenue->map(fn (TrendValue $value) => $value->aggregate)->toArray(),
                    'backgroundColor' => '#38c172',
                    'borderColor' => '#38c172',
                ],
                [
                    'label' => 'New Orders',
                    'data' => $newOrders->map(fn (TrendValue $value) => $value->aggregate)->toArray(),
                    'backgroundColor' => '#e3342f',
                    'borderColor' => '#e3342f',
                ],
            ],
            'labels' => $revenue->map(fn (TrendValue $value) => Carbon::parse($value->date)->format($period->dateFormat()))->toArray(),
        ];
    }

    protected function getOptions(): array|RawJs|null
    {
        return [
            'scales' => [
                'y' => [
                    'beginAtZero' => true,
                ],
            ],
        ];
    }

    protected function getType(): string
    {
        return 'line';
    }

    public static function canView(): bool
    {
        return auth()->user()->hasPermission('admin.widgets.revenue');
    }
}

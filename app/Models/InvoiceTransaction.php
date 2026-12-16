<?php

namespace App\Models;

use App\Classes\Price;
use App\Enums\InvoiceTransactionStatus;
use App\Observers\InvoiceTransactionObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Collection;
use OwenIt\Auditing\Contracts\Auditable;

#[ObservedBy([InvoiceTransactionObserver::class])]
class InvoiceTransaction extends Model implements Auditable
{
    use HasFactory, Traits\Auditable;

    protected $fillable = [
        'invoice_id',
        'gateway_id',
        'amount',
        'refunded_amount',
        'fee',
        'transaction_id',
        'status',
        'is_credit_transaction',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'refunded_amount' => 'decimal:2',
        'fee' => 'decimal:2',
        'status' => InvoiceTransactionStatus::class,
    ];

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function gateway()
    {
        return $this->belongsTo(Gateway::class);
    }

    /**
     * Payments that count as revenue, optionally only those in one currency.
     */
    public function scopeRevenue(Builder $query, ?string $currency = null): void
    {
        $query
            ->where('status', InvoiceTransactionStatus::Succeeded)
            ->where('is_credit_transaction', false)
            ->when($currency, fn (Builder $query) => $query->whereRelation('invoice', 'currency_code', $currency));
    }

    /**
     * Codes of the currencies that have revenue, the default currency first.
     *
     * @return Collection<int, string>
     */
    public static function revenueCurrencies(): Collection
    {
        return Invoice::whereHas('transactions', fn (Builder $query) => $query->revenue())
            ->distinct()
            ->orderBy('currency_code')
            ->pluck('currency_code')
            ->sortBy(fn (string $code) => $code !== config('settings.default_currency'))
            ->values();
    }

    /**
     * Amount that is still refundable for this transaction.
     */
    public function refundableAmount(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->amount - $this->refunded_amount
        );
    }

    /**
     * Formatted remaining amount of the invoice.
     */
    public function formattedFee(): Attribute
    {
        return Attribute::make(
            get: fn () => new Price(['price' => $this->fee, 'currency' => $this->invoice->currency])
        );
    }

    /**
     * Formatted remaining amount of the invoice.
     */
    public function formattedAmount(): Attribute
    {
        return Attribute::make(
            get: fn () => new Price(['price' => $this->amount, 'currency' => $this->invoice->currency])
        );
    }

    /**
     * Formatted refunded amount of the invoice.
     */
    public function formattedRefundedAmount(): Attribute
    {
        return Attribute::make(
            get: fn () => new Price(['price' => $this->refunded_amount, 'currency' => $this->invoice->currency])
        );
    }

    /**
     * Formatted refundable amount of the invoice.
     */
    public function formattedRefundableAmount(): Attribute
    {
        return Attribute::make(
            get: fn () => new Price(['price' => $this->refundable_amount, 'currency' => $this->invoice->currency])
        );
    }
}

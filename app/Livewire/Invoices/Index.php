<?php

namespace App\Livewire\Invoices;

use App\Classes\Price;
use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

    public string $dateFrom = '';

    public string $dateUntil = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateUntil(): void
    {
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset(['search', 'status', 'dateFrom', 'dateUntil']);
        $this->resetValidation();
        $this->resetPage();
    }

    public function render()
    {
        $this->resetValidation(['dateFrom', 'dateUntil']);

        $validator = Validator::make([
            'dateFrom' => $this->dateFrom ?: null,
            'dateUntil' => $this->dateUntil ?: null,
        ], [
            'dateFrom' => ['nullable', 'date'],
            'dateUntil' => ['nullable', 'date', ...($this->dateFrom ? ['after_or_equal:dateFrom'] : [])],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->messages() as $field => $messages) {
                $this->addError($field, $messages[0]);
            }
        }

        $query = Auth::user()->invoices()
            ->with(['user', 'snapshot', 'items'])
            ->orderBy('id', 'desc');

        $trimmed = trim($this->search);
        if ($trimmed !== '') {
            $tokens = preg_split('/\s+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach ($tokens as $token) {
                $like = '%' . $token . '%';
                $cleanToken = ltrim($token, '#');

                $query->where(function ($q) use ($like, $cleanToken) {
                    $q->where('number', 'like', $like)
                        ->orWhereHas('items', fn ($iq) => $iq->where('description', 'like', $like));

                    if ($cleanToken !== '' && $cleanToken !== $like) {
                        $q->orWhere('number', 'like', '%' . $cleanToken . '%');
                    }

                    if ($cleanToken !== '' && ctype_digit($cleanToken)) {
                        $q->orWhere('id', (int) $cleanToken);
                    }
                });
            }
        }

        if (in_array($this->status, ['pending', 'paid', 'cancelled'], true)) {
            $query->where('status', $this->status);
        }

        if (! $validator->fails()) {
            if ($this->dateFrom !== '') {
                $query->whereDate('created_at', '>=', $this->dateFrom);
            }

            if ($this->dateUntil !== '') {
                $query->whereDate('created_at', '<=', $this->dateUntil);
            }
        }

        $unpaidInvoices = Auth::user()->invoices()
            ->where('status', 'pending')
            ->with(['items', 'transactions', 'currency'])
            ->get();

        $unpaidTotals = $unpaidInvoices
            ->groupBy('currency_code')
            ->map(function ($group) {
                $currency = $group->first()->currency;
                $sum = $group->sum(fn ($invoice) => (float) $invoice->formattedRemaining->total);

                return (string) new Price([
                    'price' => $sum,
                    'currency' => $currency,
                ]);
            })
            ->values()
            ->all();

        return view('invoices.index', [
            'invoices' => $query->paginate(config('settings.pagination')),
            'unpaidCount' => $unpaidInvoices->count(),
            'unpaidTotals' => $unpaidTotals,
        ])->layoutData([
            'title' => __('invoices.invoices'),
            'sidebar' => true,
        ]);
    }
}

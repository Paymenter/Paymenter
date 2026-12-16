<?php

namespace App\Livewire\Services;

use App\Livewire\Component;
use Illuminate\Support\Facades\Auth;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public $status = null;

    public string $search = '';

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function setStatus(?string $status = null): void
    {
        $this->status = $status ?: null;
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    public function render()
    {
        $query = Auth::user()->services()
            ->with(['product.category', 'plan', 'currency'])
            ->orderBy('created_at', 'desc');

        if ($this->status) {
            $query->where('status', $this->status);
        }

        $trimmed = trim($this->search);
        if ($trimmed !== '') {
            $tokens = preg_split('/\s+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach ($tokens as $token) {
                $like = '%' . $token . '%';
                $idToken = ltrim($token, '#');

                $query->where(function ($q) use ($like, $idToken) {
                    $q->where(function ($labelQuery) use ($like) {
                        $labelQuery->whereNotNull('label')
                            ->where('label', '!=', '')
                            ->where('label', 'like', $like);
                    })->orWhere(function ($fallbackQuery) use ($like) {
                        $fallbackQuery->where(function ($emptyLabel) {
                            $emptyLabel->whereNull('label')->orWhere('label', '');
                        })->whereHas('product', fn ($pq) => $pq->where('name', 'like', $like));
                    });

                    if ($idToken !== '' && ctype_digit($idToken)) {
                        $q->orWhere('id', (int) $idToken)
                            ->orWhere('id', 'like', '%' . $idToken . '%');
                    }
                });
            }
        }

        return view('services.index', [
            'services' => $query->paginate(config('settings.pagination')),
        ])->layoutData([
            'title' => 'Services',
            'sidebar' => true,
        ]);
    }
}

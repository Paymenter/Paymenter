<?php

namespace App\Livewire\Tickets;

use App\Attributes\DisabledIf;
use App\Livewire\Component;
use App\Models\Ticket;
use Illuminate\Support\Facades\Auth;
use Livewire\WithPagination;

#[DisabledIf('tickets_disabled')]
class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $status = '';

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
        $this->status = $status ?? '';
        $this->resetPage();
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->resetPage();
    }

    public function render()
    {
        $query = Ticket::where('user_id', Auth::id())->latest();

        if (in_array($this->status, ['open', 'replied', 'closed'], true)) {
            $query->where('status', $this->status);
        }

        $trimmed = trim($this->search);
        if ($trimmed !== '') {
            $tokens = preg_split('/\s+/', $trimmed, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            foreach ($tokens as $token) {
                $like = '%' . $token . '%';
                $idToken = ltrim($token, '#');

                $query->where(function ($q) use ($like, $idToken) {
                    $q->where('subject', 'like', $like)
                        ->orWhere('department', 'like', $like);

                    if ($idToken !== '' && ctype_digit($idToken)) {
                        $q->orWhere('id', (int) $idToken)
                            ->orWhere('id', 'like', '%' . $idToken . '%');
                    }
                });
            }
        }

        return view('tickets.index', [
            'tickets' => $query->paginate(config('settings.pagination')),
        ])->layoutData([
            'title' => 'Tickets',
            'sidebar' => true,
        ]);
    }
}

<div class="container mt-14 space-y-4">
    <div class="flex flex-row justify-between items-center gap-4">
        <x-navigation.breadcrumb />
        <x-navigation.link :href="route('tickets.create')" class="flex items-center gap-2">
            <x-ri-add-line class="size-5" />
            <span>{{ __('ticket.create_ticket') }}</span>
        </x-navigation.link>
    </div>

    <div class="bg-background-secondary border border-neutral rounded-lg p-4 flex flex-col gap-3">
        <div class="flex items-center gap-2 bg-background border border-neutral rounded-lg px-3 py-2 focus-within:border-primary transition-colors">
            <x-ri-search-line class="size-5 text-base/50 shrink-0" />

            <input
                type="text"
                wire:model.live.debounce.250ms="search"
                x-on:keydown.escape="$wire.clearSearch(); $el.blur()"
                placeholder="{{ __('ticket.search_placeholder') }}"
                class="w-full bg-transparent text-sm text-base placeholder:text-base/40 border-0 p-0 focus:outline-none focus:ring-0"
            >

            <x-ri-loader-5-fill
                wire:loading
                wire:target="search,clearSearch,setStatus"
                class="size-5 text-primary animate-spin shrink-0"
            />

            @if (trim($search) !== '')
                <button
                    type="button"
                    wire:click="clearSearch"
                    title="{{ __('ticket.clear_search') }}"
                    class="inline-flex items-center justify-center rounded-md p-1 text-base/60 hover:text-base hover:bg-background-secondary transition-colors cursor-pointer shrink-0"
                >
                    <x-ri-close-line class="size-4" />
                </button>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @php
                $statuses = [
                    '' => __('ticket.all_statuses'),
                    'open' => __('ticket.statuses.open'),
                    'replied' => __('ticket.statuses.replied'),
                    'closed' => __('ticket.statuses.closed'),
                ];
                $currentStatus = (string) ($status ?? '');
            @endphp
            @foreach ($statuses as $value => $label)
                <button
                    type="button"
                    wire:click="setStatus('{{ $value }}')"
                    class="px-3 py-1.5 rounded-md text-xs font-semibold transition-colors cursor-pointer
                        {{ $currentStatus === $value
                            ? 'bg-primary text-white'
                            : 'bg-background border border-neutral text-base/70 hover:text-base' }}"
                >
                    {{ $label }}
                </button>
            @endforeach
        </div>
    </div>

    @forelse ($tickets as $ticket)
    <a href="{{ route('tickets.show', $ticket) }}" wire:navigate wire:key="ticket-{{ $ticket->id }}" class="block">
        <div class="bg-background-secondary hover:bg-background-secondary/80 border border-neutral p-4 rounded-lg mb-4">
            <div class="flex items-center justify-between mb-2">
                <div class="flex items-center gap-3">
                    <div class="bg-secondary/10 p-2 rounded-lg">
                        <x-ri-ticket-line class="size-5 text-secondary" />
                    </div>
                    <span class="font-medium">#{{ $ticket->id }} - {{ $ticket->subject }}</span>
                </div>
                <div class="size-5 rounded-md p-0.5
                    @if ($ticket->status == 'open') text-success bg-success/20 
                    @elseif($ticket->status == 'closed') text-inactive bg-inactive/20
                    @else text-info bg-info/20 
                    @endif">
                    @if ($ticket->status == 'open')
                        <x-ri-add-circle-fill />
                    @elseif($ticket->status == 'closed')
                        <x-ri-forbid-fill />
                    @elseif($ticket->status == 'replied')
                        <x-ri-chat-smile-2-fill />
                    @endif
                </div>
            </div>
            <p class="text-base text-sm">
                {{ __('ticket.last_activity') }}
                {{ $ticket->messages()->orderBy('created_at', 'desc')->first()?->created_at->diffForHumans() }}
                {{ $ticket->department ? ' - ' . $ticket->department : '' }}
            </p>
        </div>
    </a>
    @empty
    <div class="bg-background-secondary border border-neutral p-4 rounded-lg">
        <p class="text-base text-sm">{{ __('ticket.no_tickets') }}</p>
    </div>
    @endforelse

    {{ $tickets->links() }}
</div>
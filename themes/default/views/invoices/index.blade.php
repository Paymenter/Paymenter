<div class="container mt-14 space-y-4">
    <x-navigation.breadcrumb />

    <section class="bg-background-secondary border border-neutral rounded-lg p-4 sm:p-6 space-y-4" aria-label="{{ __('invoices.filters') }}">
        <div class="flex items-center gap-2 bg-background border border-neutral rounded-lg px-3 py-2 focus-within:border-primary transition-colors">
            <x-ri-search-line class="size-5 text-base/50 shrink-0" />

            <input
                type="text"
                wire:model.live.debounce.250ms="search"
                x-on:keydown.escape="$wire.clearSearch(); $el.blur()"
                placeholder="{{ __('invoices.search_placeholder') }}"
                class="w-full bg-transparent text-sm text-base placeholder:text-base/40 border-0 p-0 focus:outline-none focus:ring-0"
            >

            <x-ri-loader-5-fill
                wire:loading
                wire:target="search,clearSearch,status,dateFrom,dateUntil,clearFilters"
                class="size-5 text-primary animate-spin shrink-0"
            />

            @if (trim($search) !== '')
                <button
                    type="button"
                    wire:click="clearSearch"
                    title="{{ __('invoices.clear_search') }}"
                    class="inline-flex items-center justify-center rounded-md p-1 text-base/60 hover:text-base hover:bg-background-secondary transition-colors cursor-pointer shrink-0"
                >
                    <x-ri-close-line class="size-4" />
                </button>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4 items-end">
            <x-form.select name="status" :label="__('invoices.status')" wire:model.live="status">
                <option value="">{{ __('invoices.all_statuses') }}</option>
                <option value="pending">{{ __('invoices.pending') }}</option>
                <option value="paid">{{ __('invoices.paid') }}</option>
                <option value="cancelled">{{ __('invoices.cancelled') }}</option>
            </x-form.select>
            <x-form.input name="dateFrom" type="date" :label="__('invoices.issued_from')" wire:model.live="dateFrom" />
            <x-form.input name="dateUntil" type="date" :label="__('invoices.issued_until')" wire:model.live="dateUntil" />
            <x-button.secondary type="button" wire:click="clearFilters">
                <x-ri-refresh-line class="size-4" />
                {{ __('invoices.clear_filters') }}
            </x-button.secondary>
        </div>
        @error('dateFrom') <p class="text-red-500 text-sm mt-2">{{ $message }}</p> @enderror
        @error('dateUntil') <p class="text-red-500 text-sm mt-2">{{ $message }}</p> @enderror
    </section>

    @forelse ($invoices as $invoice)
    <a href="{{ route('invoices.show', $invoice) }}" wire:navigate wire:key="invoice-{{ $invoice->id }}" class="block">
        <div class="bg-background-secondary hover:bg-background-secondary/80 border border-neutral p-4 rounded-lg mb-4">
        <div class="flex items-center justify-between mb-2">
            <div class="flex items-center gap-3">
            <div class="bg-secondary/10 p-2 rounded-lg">
                <x-ri-bill-line class="size-5 text-secondary" />
            </div>
            <span class="font-medium">{{ !$invoice->number && config('settings.invoice_proforma', false) ? __('invoices.proforma_invoice', ['id' => $invoice->id]) : __('invoices.invoice', ['id' => $invoice->number]) }}</span>
            <span class="text-base/50 font-semibold">
                <x-ri-circle-fill class="size-1 text-base/20" />
            </span>
            <span class="text-base text-sm">{{ $invoice->formattedTotal }}</span>
            </div>
            <div class="size-5 rounded-md p-0.5
                @if ($invoice->status == 'paid') text-success bg-success/20
                @elseif($invoice->status == 'cancelled') text-info bg-info/20
                @else text-warning bg-warning/20
                @endif">
                @if ($invoice->status == 'paid')
                    <x-ri-checkbox-circle-fill />
                @elseif($invoice->status == 'cancelled')
                    <x-ri-forbid-fill />
                @elseif($invoice->status == 'pending')
                    <x-ri-error-warning-fill />
                @endif
            </div>
        </div>
        @foreach ($invoice->items as $item)
            <p class="text-base text-sm">{{ __('invoices.item') }}: {{ $item->description }} ({{ __('invoices.invoice_date')}}: {{ $invoice->created_at->format('d M Y') }})</p>
        @endforeach
        </div>
    </a>
    @empty
    <div class="bg-background-secondary border border-neutral p-4 rounded-lg">
        <p class="text-base text-sm">{{ __('invoices.no_invoices') }}</p>
    </div>
    @endforelse

    {{ $invoices->links() }}
</div>

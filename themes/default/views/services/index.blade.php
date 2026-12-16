<div class="container mt-14 space-y-4">
    <x-navigation.breadcrumb />

    <div class="bg-background-secondary border border-neutral rounded-lg p-4 flex flex-col gap-3">
        <div class="flex items-center gap-2 bg-background border border-neutral rounded-lg px-3 py-2 focus-within:border-primary transition-colors">
            <x-ri-search-line class="size-5 text-base/50 shrink-0" />

            <input
                type="text"
                wire:model.live.debounce.250ms="search"
                x-on:keydown.escape="$wire.clearSearch(); $el.blur()"
                placeholder="{{ __('services.search_placeholder') }}"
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
                    title="{{ __('services.clear_search') }}"
                    class="inline-flex items-center justify-center rounded-md p-1 text-base/60 hover:text-base hover:bg-background-secondary transition-colors cursor-pointer shrink-0"
                >
                    <x-ri-close-line class="size-4" />
                </button>
            @endif
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @php
                $statuses = [
                    '' => __('services.all_statuses'),
                    'active' => __('services.statuses.active'),
                    'pending' => __('services.statuses.pending'),
                    'suspended' => __('services.statuses.suspended'),
                    'cancelled' => __('services.statuses.cancelled'),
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

    @forelse ($services as $service)
    <a href="{{ route('services.show', $service) }}" wire:navigate wire:key="service-{{ $service->id }}" class="block">
        <div class="bg-background-secondary hover:bg-background-secondary/80 border border-neutral p-4 rounded-lg mb-4">
        <div class="flex items-center justify-between mb-2">
            <div class="flex items-center gap-3">
            <div class="bg-secondary/10 p-2 rounded-lg">
                <x-ri-instance-line class="size-5 text-secondary" />
            </div>
            <span class="font-medium">{{ $service->label }}</span>
            </div>
            <div class="size-5 rounded-md p-0.5
                @if ($service->status == 'active') text-success bg-success/20 
                @elseif($service->status == 'suspended' || $service->status == 'cancelled') text-inactive bg-inactive/20
                @else text-warning bg-warning/20 
                @endif">
                @if ($service->status == 'active')
                    <x-ri-checkbox-circle-fill />
                @elseif($service->status == 'suspended' || $service->status == 'cancelled')
                    <x-ri-forbid-fill />
                @elseif($service->status == 'pending')
                    <x-ri-error-warning-fill />
                @endif
            </div>
        </div>
        <div class="text-base text-sm flex gap-1">
            {{
                in_array($service->plan->type, ['recurring']) ?  __('services.every_period', [
                'period' => $service->plan->billing_period > 1 ? $service->plan->billing_period : '',
                'unit' => trans_choice(__('services.billing_cycles.' . $service->plan->billing_unit),
                $service->plan->billing_period)
                ]) : '' }}
                @if($service->expires_at && $service->expires_at > now())
                -  {{ __('services.renews_in') }} 
                <x-tooltip :message="$service->expires_at->format('M d, Y')">
                    {{ $service->expires_at->longAbsoluteDiffForHumans() }}
                </x-tooltip>
                @endif
            </div>
        </div>
    </a>
    @empty
    <div class="bg-background-secondary border border-neutral p-4 rounded-lg">
        <p class="text-base text-sm">{{ __('services.no_services') }}</p>
    </div>
    @endforelse

    {{ $services->links() }}
</div>

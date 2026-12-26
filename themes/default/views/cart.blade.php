<div class="container mt-14 pb-12">
    <div class="flex flex-col md:grid md:grid-cols-4 gap-6">
        <div class="flex flex-col col-span-3 gap-4">
            @if (Cart::items()->count() === 0)
                <div class="bg-background-secondary border border-neutral rounded-lg p-8 flex flex-col items-center justify-center gap-4 text-center">
                    <x-ri-shopping-bag-line class="size-10 text-base/40" />
                    <h1 class="text-xl font-semibold text-base">
                        {{ __('product.empty_cart') }}
                    </h1>
                    <a href="{{ route('home') }}" wire:navigate>
                        <x-button.primary class="h-fit !w-fit">
                            <x-ri-store-2-line class="size-4" />
                            <span>{{ __('navigation.shop') }}</span>
                        </x-button.primary>
                    </a>
                </div>
            @endif

            @foreach (Cart::items() as $item)
                <div class="bg-background-secondary border border-neutral rounded-lg p-5 flex flex-col gap-4">
                    <div class="flex flex-wrap items-start justify-between gap-3 pb-3 border-b border-neutral">
                        <div class="flex flex-col gap-0.5 min-w-0">
                            <h2 class="text-xl font-semibold text-base break-words">
                                {{ $item->product->name }}
                            </h2>
                            @if (!empty($item->plan?->name))
                                <span class="text-xs text-base/60">
                                    {{ $item->plan->name }}
                                </span>
                            @endif
                        </div>

                        <div class="flex flex-col items-end shrink-0">
                            <span class="text-xl font-bold text-primary whitespace-nowrap">
                                {{ $item->price->format($item->price->total * $item->quantity) }}
                            </span>
                            @if ($item->quantity > 1)
                                <span class="text-xs text-base/60 whitespace-nowrap">
                                    {{ __('product.each', ['price' => $item->price]) }}
                                </span>
                            @endif
                        </div>
                    </div>

                    @if (!empty($item->config_options))
                        <ul class="flex flex-col gap-1 text-sm">
                            @foreach ($item->config_options as $option)
                                <li class="flex flex-wrap items-baseline gap-1.5">
                                    <span class="text-base/60">{{ $option['option_name'] }}:</span>
                                    <span class="font-medium text-base">{{ $option['value_name'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-3 border-t border-neutral">
                        <div>
                            @if ($item->product->allow_quantity == 'combined')
                                <div class="flex flex-row gap-1 items-center">
                                    <x-button.secondary
                                        wire:click="updateQuantity({{ $item->id }}, {{ $item->quantity - 1 }})"
                                        class="h-10 !w-fit">
                                        -
                                    </x-button.secondary>
                                    <x-form.input class="h-10 text-center" disabled divClass="!mt-0 !w-14" value="{{ $item->quantity }}" name="quantity" />
                                    <x-button.secondary
                                        wire:click="updateQuantity({{ $item->id }}, {{ $item->quantity + 1 }});"
                                        class="h-10 !w-fit">
                                        +
                                    </x-button.secondary>
                                </div>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($item->product->plans->count() > 1 || $item->product->configOptions->isNotEmpty() || !empty($item->checkout_config))
                                <a href="{{ route('products.checkout', [$item->product->category, $item->product, 'edit' => $item->id]) }}"
                                    wire:navigate>
                                    <x-button.secondary class="h-fit !w-fit text-xs">
                                        <x-ri-edit-line class="size-4" />
                                        <span>{{ __('product.edit') }}</span>
                                    </x-button.secondary>
                                </a>
                            @endif
                            <x-button.danger wire:click="removeProduct({{ $item->id }})" class="h-fit !w-fit text-xs">
                                <x-loading target="removeProduct({{ $item->id }})" />
                                <div wire:loading.remove wire:target="removeProduct({{ $item->id }})" class="flex items-center gap-2">
                                    <x-ri-delete-bin-line class="size-4" />
                                    <span>{{ __('product.remove') }}</span>
                                </div>
                            </x-button.danger>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="flex flex-col gap-4 col-span-1">
            @if (Cart::items()->count() > 0)
                <div class="flex flex-col gap-4 w-full bg-background-secondary border border-neutral p-5 rounded-lg h-fit md:sticky md:top-20">
                    <h2 class="text-xl font-semibold pb-3 border-b border-neutral">
                        {{ __('product.order_summary') }}
                    </h2>

                    <div class="flex items-end gap-2">
                        @if (!$coupon)
                            <div class="flex-1 min-w-0">
                                <x-form.input wire:model="coupon" wire:keydown.enter="applyCoupon" name="coupon" :label="__('product.coupon')" divClass="!mt-0" class="h-10" />
                            </div>
                            <x-button.primary wire:click="applyCoupon" class="h-10 !w-fit shrink-0" wire:loading.attr="disabled">
                                <x-loading target="applyCoupon" />
                                <div wire:loading.remove wire:target="applyCoupon">
                                    {{ __('product.apply') }}
                                </div>
                            </x-button.primary>
                        @else
                            <div class="flex items-center justify-between gap-2 w-full bg-background border border-neutral rounded-md px-3 py-2">
                                <span class="text-sm font-semibold text-primary font-mono truncate">{{ $coupon->code }}</span>
                                <x-button.secondary wire:click="removeCoupon" class="h-fit !w-fit text-xs">
                                    {{ __('product.remove') }}
                                </x-button.secondary>
                            </div>
                        @endif
                    </div>

                    <div class="flex flex-col gap-1.5 pt-3 border-t border-neutral">
                        <div class="text-sm flex justify-between gap-2 text-base/70">
                            <span>{{ __('invoices.subtotal') }}</span>
                            <span class="whitespace-nowrap">{{ $total->format($total->subtotal) }}</span>
                        </div>
                        @if ($total->tax > 0)
                            <div class="text-sm flex justify-between gap-2 text-base/70">
                                <span>{{ \App\Classes\Settings::tax()->name }} ({{ \App\Classes\Settings::tax()->rate }}%)</span>
                                <span class="whitespace-nowrap">{{ $total->format($total->tax) }}</span>
                            </div>
                        @endif
                        <div class="flex items-center justify-between gap-3 pt-1">
                            <h4 class="text-sm font-semibold text-base/80 leading-snug">{{ __('invoices.total') }}</h4>
                            <span class="text-xl font-bold text-primary whitespace-nowrap shrink-0">{{ $total->format($total->total) }}</span>
                        </div>
                    </div>

                    <div class="flex flex-col gap-3 pt-3 border-t border-neutral">
                        @if (config('settings.tos'))
                            <div class="text-xs text-base/70">
                                <x-form.checkbox wire:model="tos" name="tos">
                                    {{ __('product.tos') }}
                                    <a href="{{ config('settings.tos') }}" target="_blank" class="text-primary hover:underline">
                                        {{ __('product.tos_link') }}
                                    </a>
                                </x-form.checkbox>
                            </div>
                        @endif

                        <x-button.primary wire:click="checkout" class="w-full" wire:loading.attr="disabled">
                            <x-loading target="checkout" />
                            <div wire:loading.remove wire:target="checkout">
                                {{ __('product.checkout') }}
                            </div>
                        </x-button.primary>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

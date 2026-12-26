<div class="container mt-14 flex flex-col md:grid md:grid-cols-4 gap-6 pb-12">
    <div class="flex flex-col gap-5 w-full col-span-3">
        <div class="flex flex-col gap-2">
            <h1 class="text-3xl font-bold">{{ $product->name }}</h1>
            @if ($product->image || $product->description)
                <div class="flex flex-row w-full gap-4 items-start">
                    @if ($product->image)
                        <img src="{{ Storage::url($product->image) }}" alt="{{ $product->name }}" class="max-w-40 rounded-md">
                    @endif
                    @if ($product->description)
                        <div class="max-h-28 overflow-y-auto w-full">
                            <article class="prose dark:prose-invert prose-sm">
                                {!! $product->description !!}
                            </article>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        @if ($product->availablePlans()->count() > 1)
            <div class="flex flex-col gap-2">
                <label class="text-sm font-medium text-primary-100">
                    {{ __('general.select_plan') }}
                </label>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @foreach ($product->availablePlans() as $availablePlan)
                        @php
                            $isSelectedPlan = (int) $plan_id === (int) $availablePlan->id;
                        @endphp
                        <label
                            for="plan_option_{{ $availablePlan->id }}"
                            class="flex items-center justify-between gap-3 px-4 py-3 rounded-lg border transition-colors cursor-pointer {{ $isSelectedPlan ? 'border-primary bg-primary/10' : 'border-neutral bg-background-secondary hover:border-primary' }}"
                        >
                            <div class="flex items-center gap-2.5 min-w-0">
                                <input
                                    type="radio"
                                    id="plan_option_{{ $availablePlan->id }}"
                                    name="plan_id"
                                    wire:model.live="plan_id"
                                    value="{{ $availablePlan->id }}"
                                    class="shrink-0 accent-primary cursor-pointer"
                                />
                                <span class="text-sm font-medium text-base truncate">
                                    {{ $availablePlan->name }}
                                </span>
                            </div>
                            <div class="flex flex-col items-end shrink-0">
                                <span class="text-xs font-semibold text-primary whitespace-nowrap">
                                    {{ $availablePlan->price()->formatted->price }}
                                </span>
                                @if ($availablePlan->price()->has_setup_fee)
                                    <span class="text-xs text-base/60 whitespace-nowrap">
                                        + {{ $availablePlan->price()->formatted->setup_fee }} {{ __('product.setup_fee') }}
                                    </span>
                                @endif
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>
        @endif

        @foreach ($product->configOptions as $configOption)
            @php
                $showPriceTag = $configOption->children->filter(fn ($value) => !$value->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit)->is_free)->count() > 0;
            @endphp

            @if ($configOption->type == 'radio')
                @php
                    $selectedOptionId = $configOptions[$configOption->id] ?? null;
                @endphp
                <div class="flex flex-col gap-2">
                    <label class="text-sm font-medium text-primary-100">
                        {{ $configOption->label ?? $configOption->name }}
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        @foreach ($configOption->children as $configOptionValue)
                            @php
                                $isSelected = (string) $selectedOptionId === (string) $configOptionValue->id;
                                $optionPrice = $configOptionValue->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit);
                            @endphp
                            <label
                                for="config_option_{{ $configOptionValue->id }}"
                                class="flex items-center justify-between gap-3 px-4 py-3 rounded-lg border transition-colors cursor-pointer {{ $isSelected ? 'border-primary bg-primary/10' : 'border-neutral bg-background-secondary hover:border-primary' }}"
                            >
                                <div class="flex items-center gap-2.5 min-w-0">
                                    <input
                                        type="radio"
                                        id="config_option_{{ $configOptionValue->id }}"
                                        name="configOptions[{{ $configOption->id }}]"
                                        wire:model.live="configOptions.{{ $configOption->id }}"
                                        value="{{ $configOptionValue->id }}"
                                        class="shrink-0 accent-primary cursor-pointer"
                                    />
                                    <span class="text-sm font-medium text-base truncate">
                                        {{ $configOptionValue->name }}
                                    </span>
                                </div>
                                @if ($showPriceTag && $optionPrice->available)
                                    <span class="text-xs font-semibold whitespace-nowrap shrink-0 {{ $optionPrice->is_free ? 'text-green-500' : 'text-primary' }}">
                                        {{ $optionPrice }}
                                    </span>
                                @endif
                            </label>
                        @endforeach
                    </div>
                    @isset($configOption->description)
                        <p class="text-xs text-primary-500">{{ $configOption->description }}</p>
                    @endisset
                </div>
            @else
                <x-form.configoption :config="$configOption" :name="'configOptions.' . $configOption->id" :showPriceTag="$showPriceTag" :plan="$plan">
                    @if ($configOption->type == 'select')
                        @foreach ($configOption->children as $configOptionValue)
                            <option value="{{ $configOptionValue->id }}">
                                {{ $configOptionValue->name }}
                                {{ ($showPriceTag && $configOptionValue->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit)->available) ? ' - ' . $configOptionValue->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit) : '' }}
                            </option>
                        @endforeach
                    @endif
                </x-form.configoption>
            @endif
        @endforeach

        @foreach ($this->getCheckoutConfig() as $configOption)
            @php $configOption = (object) $configOption; @endphp
            @if ($configOption->type == 'radio')
                @php
                    $selectedCheckoutVal = $checkoutConfig[$configOption->name] ?? null;
                @endphp
                <div class="flex flex-col gap-2">
                    <label class="text-sm font-medium text-primary-100">
                        {{ __($configOption->label ?? $configOption->name) }}
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                        @foreach ($configOption->options as $configOptionValue => $configOptionValueName)
                            @php
                                $isSelected = (string) $selectedCheckoutVal === (string) $configOptionValue;
                            @endphp
                            <label
                                for="checkout_config_{{ $configOption->name }}_{{ $configOptionValue }}"
                                class="flex items-center gap-3 px-4 py-3 rounded-lg border transition-colors cursor-pointer {{ $isSelected ? 'border-primary bg-primary/10' : 'border-neutral bg-background-secondary hover:border-primary' }}"
                            >
                                <input
                                    type="radio"
                                    id="checkout_config_{{ $configOption->name }}_{{ $configOptionValue }}"
                                    name="{{ $configOption->name }}"
                                    wire:model.live="checkoutConfig.{{ $configOption->name }}"
                                    value="{{ $configOptionValue }}"
                                    class="shrink-0 accent-primary cursor-pointer"
                                />
                                <span class="text-sm font-medium text-base truncate">
                                    {{ $configOptionValueName }}
                                </span>
                            </label>
                        @endforeach
                    </div>
                    @isset($configOption->description)
                        <p class="text-xs text-primary-500">{{ $configOption->description }}</p>
                    @endisset
                </div>
            @else
                <x-form.configoption :config="$configOption" :name="'checkoutConfig.' . $configOption->name">
                    @if ($configOption->type == 'select')
                        @foreach ($configOption->options as $configOptionValue => $configOptionValueName)
                            <option value="{{ $configOptionValue }}">
                                {{ $configOptionValueName }}
                            </option>
                        @endforeach
                    @endif
                </x-form.configoption>
            @endif
        @endforeach
    </div>

    <div class="flex flex-col gap-3 w-full col-span-1 bg-background-secondary border border-neutral p-5 rounded-lg h-fit md:sticky md:top-20">
        <h2 class="text-xl font-semibold pb-3 border-b border-neutral">
            {{ __('product.order_summary') }}
        </h2>

        <div class="flex flex-col gap-2 text-sm">
            <div class="flex items-baseline justify-between gap-2">
                <span class="font-medium text-base">{{ $product->name }}</span>
                <span class="font-semibold text-base whitespace-nowrap">{{ $plan->price()->formatted->price }}</span>
            </div>

            @if ($product->configOptions->count() > 0)
                <div class="flex flex-col gap-1.5 pt-2 border-t border-neutral">
                    @foreach ($product->configOptions as $opt)
                        @php
                            $val = $configOptions[$opt->id] ?? null;
                            $displayVal = null;
                            $displayPrice = null;

                            if ($opt->type === 'checkbox') {
                                if ($val) {
                                    $displayVal = '✓';
                                    $cp = $opt->children->first()?->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit);
                                    if ($cp && $cp->available && !$cp->is_free) {
                                        $displayPrice = (string) $cp;
                                    }
                                }
                            } elseif (in_array($opt->type, ['text', 'number'], true)) {
                                if ($val !== null && $val !== '') {
                                    $displayVal = (string) $val;
                                }
                            } else {
                                $selectedChild = $opt->children->firstWhere('id', $val);
                                if ($selectedChild) {
                                    $displayVal = $selectedChild->name;
                                    $cp = $selectedChild->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit);
                                    if ($cp && $cp->available && !$cp->is_free) {
                                        $displayPrice = (string) $cp;
                                    }
                                }
                            }
                        @endphp
                        @if ($displayVal !== null)
                            <div class="flex items-baseline justify-between gap-2 text-xs">
                                <span class="text-base/60 truncate">
                                    {{ $opt->name }}: <strong class="text-base font-medium">{{ $displayVal }}</strong>
                                </span>
                                @if ($displayPrice)
                                    <span class="font-medium text-base whitespace-nowrap">+ {{ $displayPrice }}</span>
                                @endif
                            </div>
                        @endif
                    @endforeach
                </div>
            @endif
        </div>

        <div class="flex flex-col gap-1.5 pt-3 border-t border-neutral">
            @if ($total->total_tax > 0)
                <div class="text-sm flex justify-between gap-2 text-base/70">
                    <span>{{ __('invoices.subtotal') }}:</span>
                    <span class="whitespace-nowrap">{{ $total->format($total->subtotal) }}</span>
                </div>
                <div class="text-sm flex justify-between gap-2 text-base/70">
                    <span>{{ \App\Classes\Settings::tax()->name }} ({{ \App\Classes\Settings::tax()->rate }}%):</span>
                    <span class="whitespace-nowrap">{{ $total->formatted->total_tax }}</span>
                </div>
            @endif
            <div class="flex items-center justify-between gap-3 pt-1">
                <h4 class="text-sm font-semibold text-base/80 leading-snug">{{ __('product.total_today') }}</h4>
                <span class="text-xl font-bold text-primary whitespace-nowrap shrink-0">{{ $total }}</span>
            </div>
            @if ($total->setup_fee > 0 && $plan->type == 'recurring')
                <div class="text-xs text-base/60 flex justify-between gap-2">
                    <span>{{ __('product.then_after_x', ['time' => $plan->billing_period . ' ' . trans_choice(__('services.billing_cycles.' . $plan->billing_unit), $plan->billing_period)]) }}:</span>
                    <span class="whitespace-nowrap">{{ $total->format($total->price) }}</span>
                </div>
            @endif
        </div>

        @if (($product->stock > 0 || !$product->stock) && $product->price()->available)
            <div class="pt-1">
                <x-button.primary wire:click="checkout" wire:loading.attr="disabled">
                    <x-loading target="checkout" />
                    <div wire:loading.remove wire:target="checkout">
                        {{ __('product.checkout') }}
                    </div>
                </x-button.primary>
            </div>
        @endif
    </div>
</div>

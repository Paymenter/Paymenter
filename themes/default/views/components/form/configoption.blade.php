<div class="flex flex-col gap-1">
    @switch($config->type)
        @case('select')
            <x-form.select name="{{ $name }}" :label="__($config->label ?? $config->name)" :required="$config->required ?? false"
                :selected="config('configs.' . $config->name)" :multiple="$config->multiple ?? false"
                wire:model.live="{{ $name }}" :placeholder="$config->placeholder ?? ''">
                {{ $slot }}
            </x-form.select>
        @break

        @case('slider')
            <div x-data="{
                options: @js($config->children->map(fn($child) => ['option' => $child->name, 'value' => $child->id, 'price' => ($showPriceTag && $child->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit)->available) ? (string)$child->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit) : '', 'is_free' => (bool)$child->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit)->is_free])->values()),
                showPriceTag: @js($showPriceTag),
                selectedOption: 0,
                backendOption: $wire.entangle('{{ $name }}').live,
                progressOption: '0%',

                init() {
                    const initialValue = this.$wire.get('{{ $name }}');
                    const foundIndex = this.options.findIndex(plan => plan.value == initialValue);
                    if (foundIndex !== -1) {
                        this.selectedOption = foundIndex;
                    }
                    this.updateSliderVisuals();
                    $watch('selectedOption', Alpine.debounce(() => {
                        if (this.options[this.selectedOption]) {
                            this.backendOption = this.options[this.selectedOption].value;
                        }
                    }, 200));
                },

                get currentOption() {
                    return this.options[this.selectedOption] || { option: '', price: '', is_free: true };
                },

                updateSliderVisuals() {
                    if (this.options.length <= 1) {
                        this.progressOption = '100%';
                        return;
                    }
                    this.progressOption = `${(this.selectedOption / (this.options.length - 1)) * 100}%`;
                },

                setOptionValue(index) {
                    this.selectedOption = parseInt(index);
                    this.updateSliderVisuals();
                }
            }" class="flex flex-col gap-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <label for="{{ $name }}" class="text-sm font-medium text-primary-100">
                        {{ $config->label ?? $config->name }}
                    </label>
                    <div class="flex items-center gap-2 px-2.5 py-1 rounded-md bg-background-secondary border border-neutral text-xs font-semibold">
                        <span class="text-base" x-text="currentOption.option"></span>
                        @if($showPriceTag)
                            <span x-show="currentOption.price" class="text-primary" x-text="currentOption.price"></span>
                        @endif
                    </div>
                </div>

                <div class="bg-background-secondary border border-neutral rounded-lg p-4 flex flex-col gap-3">
                    <div class="relative flex items-center py-1" :style="`--progress:${progressOption}`" wire:ignore>
                        <div class="
                            absolute left-2 right-2 h-1.5 bg-neutral rounded-full overflow-hidden
                            before:absolute before:inset-0 before:bg-primary
                            before:[mask-image:_linear-gradient(to_right,theme(colors.white),theme(colors.white)_var(--progress),transparent_var(--progress))]
                            [&[x-cloak]]:hidden" aria-hidden="true" x-cloak></div>
                        <input class="
                            relative appearance-none cursor-pointer w-full bg-transparent focus:outline-none
                            [&::-webkit-slider-thumb]:appearance-none [&::-webkit-slider-thumb]:h-5 [&::-webkit-slider-thumb]:w-5
                            [&::-webkit-slider-thumb]:rounded-full [&::-webkit-slider-thumb]:bg-white [&::-webkit-slider-thumb]:border-2 [&::-webkit-slider-thumb]:border-primary [&::-webkit-slider-thumb]:shadow
                            [&::-webkit-slider-thumb]:focus:ring-0 [&::-moz-range-thumb]:h-5 [&::-moz-range-thumb]:w-5
                            [&::-moz-range-thumb]:rounded-full [&::-moz-range-thumb]:bg-white [&::-moz-range-thumb]:border-2 [&::-moz-range-thumb]:border-primary
                            [&::-moz-range-thumb]:shadow [&::-moz-range-thumb]:focus:ring-0
                        " type="range" min="0" :max="Math.max(0, options.length - 1)" x-model="selectedOption" @input="setOptionValue(selectedOption)" aria-label="Option Slider" name="{{ $name }}" id="{{ $name }}" />
                    </div>

                    <div class="grid gap-2" style="grid-template-columns: repeat(auto-fit, minmax(76px, 1fr));">
                        @foreach($config->children as $child)
                            @php
                                $childPriceObj = $child->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit);
                            @endphp
                            <button
                                type="button"
                                @click="setOptionValue({{ $loop->index }})"
                                :class="selectedOption == {{ $loop->index }} ? 'border-primary bg-primary/10 text-base' : 'border-neutral bg-background text-base/70 hover:border-primary'"
                                class="flex flex-col items-center justify-center px-2 py-1.5 rounded-md border text-center transition-colors cursor-pointer"
                            >
                                <span class="text-xs font-semibold whitespace-nowrap">
                                    {{ $child->name }}
                                </span>
                                @if($showPriceTag && $childPriceObj->available)
                                    <span class="text-xs whitespace-nowrap {{ $childPriceObj->is_free ? 'text-green-500' : 'text-base/50' }}">
                                        {{ $childPriceObj }}
                                    </span>
                                @endif
                            </button>
                        @endforeach
                    </div>
                </div>
            </div>
        @break

        @case('text')
        @case('password')

        @case('email')
        @case('number')

        @case('color')
        @case('file')
            <x-form.input name="{{ $name }}" :type="$config->type" :label="__($config->label ?? $config->name)"
                :placeholder="$config->default ?? ''" :required="$config->required ?? false" wire:model.live="{{ $name }}" :placeholder="$config->placeholder ?? ''" />
        @break

        @case('checkbox')
            <x-form.checkbox name="{{ $name }}" type="checkbox" :label="__($config->label ?? $config->name) . (($showPriceTag && $config->children->first()->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit)->available) ? ' - ' . $config->children->first()->price(billing_period: $plan->billing_period, billing_unit: $plan->billing_unit) : '')"
                :required="$config->required ?? false" wire:model.live="{{ $name }}" />
        @break

        @case('radio')
            <x-form.radio name="{{ $name }}" :label="__($config->label ?? $config->name)" :required="$config->required ?? false" wire:model.live="{{ $name }}">
                {{  $slot }}
            </x-form.radio>
        @break

        @default
    @endswitch
    @isset($config->description)
        @isset($config->link)
            <a href="{{ $config->link }}" class="text-xs text-primary-500 hover:underline hover:text-secondary group">
                {{ $config->description }}
                <x-ri-arrow-right-long-line class="ml-1 size-3 inline-block -rotate-45 group-hover:rotate-0 transition" />
            </a>
        @else
            <p class="text-xs text-primary-500">{{ $config->description }}</p>
        @endisset
    @endisset
</div>

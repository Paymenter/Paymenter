@props(['name', 'label' => null, 'required' => false, 'divClass' => null, 'class' => null, 'placeholder' => null, 'id' => null, 'type' => null, 'hideRequiredIndicator' => false, 'dirty' => false, 'showPasswordToggle' => true])
<fieldset class="flex flex-col w-full {{ $divClass ?? '' }}">
    @if ($label)
        <label for="{{ $name }}" class="mb-1 text-sm text-primary-100">
            {{ $label }}
            @if ($required && !$hideRequiredIndicator)
                <span class="text-red-500">*</span>
            @endif
        </label>
    @endif
    @if (($type ?? 'text') === 'password' && $showPasswordToggle)
        <div x-data="{ show: false }"
            @if ($dirty && isset($attributes['wire:model'])) wire:dirty.class="!border-yellow-600" @endif
            class="flex items-center gap-2 w-full bg-background-secondary border border-neutral rounded-md shadow-sm focus-within:border-primary transition-all duration-300 ease-in-out">
            <input :type="show ? 'text' : 'password'" id="{{ $id ?? $name }}" name="{{ $name }}"
                class="block w-full text-sm text-base bg-transparent border-0 px-2.5 py-2.5 focus:outline-none focus:ring-0 disabled:bg-background-secondary/50 disabled:cursor-not-allowed {{ $class ?? '' }}"
                placeholder="{{ $placeholder ?? ($label ?? '') }}"
                {{ $attributes->except(['placeholder', 'label', 'id', 'name', 'type', 'class', 'divClass', 'required', 'hideRequiredIndicator', 'dirty', 'showPasswordToggle']) }} @required($required) />
            <button type="button" tabindex="-1" x-on:click="show = !show"
                :aria-pressed="show.toString()"
                :aria-label="show ? @js(__('common.hide_password')) : @js(__('common.show_password'))"
                class="px-2.5 text-base/50 hover:text-base transition-colors cursor-pointer shrink-0">
                <x-ri-eye-line x-show="!show" class="size-4" />
                <x-ri-eye-off-line x-cloak x-show="show" class="size-4" />
            </button>
        </div>
    @else
        <input type="{{ $type ?? 'text' }}" id="{{ $id ?? $name }}" name="{{ $name }}"
            class="block w-full text-sm text-base bg-background-secondary border border-neutral rounded-md shadow-sm focus:outline-none transition-all duration-300 ease-in-out disabled:bg-background-secondary/50 disabled:cursor-not-allowed {{ $class ?? '' }} @if ($type !== 'color') px-2.5 py-2.5 @endif"
            placeholder="{{ $placeholder ?? ($label ?? '') }}"
            @if ($dirty && isset($attributes['wire:model'])) wire:dirty.class="!border-yellow-600" @endif
            {{ $attributes->except(['placeholder', 'label', 'id', 'name', 'type', 'class', 'divClass', 'required', 'hideRequiredIndicator', 'dirty', 'showPasswordToggle']) }} @required($required) />
    @endif
    @error($name)
        <p class="text-red-500 text-xs">{{ $message }}</p>
    @enderror
</fieldset>

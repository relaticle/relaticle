@php
    use Relaticle\EmailIntegration\Enums\EmailPrivacyTier;

    $statePath = $getStatePath();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div class="mb-4 space-y-1 wrap-anywhere text-sm">
        <p class="font-medium text-gray-950 dark:text-white">{{ __('filament/pages/record-emails.actions.request_access.recipient', ['name' => $ownerName]) }}</p>
        @if ($subject !== null)
            <p class="text-gray-950 dark:text-white">{{ $subject }}</p>
        @endif
        <p class="text-gray-600 dark:text-gray-400">{{ $context }}</p>
    </div>
    <div class="space-y-2" role="radiogroup" aria-label="{{ $getLabel() }}">
        @foreach ($getOptions() as $value => $label)
            <label class="ei-sharing-card" wire:key="{{ $statePath }}-{{ $value }}">
                <span class="ei-sharing-card-icon flex h-9 w-9 shrink-0 items-center justify-center rounded-lg bg-gray-100 text-gray-500 transition dark:bg-white/10 dark:text-gray-400">
                    <x-filament::icon :icon="EmailPrivacyTier::from($value)->getIcon()" class="h-5 w-5" />
                </span>

                <span class="min-w-0 flex-1">
                    <span class="ei-sharing-card-title block text-sm font-medium text-gray-950 dark:text-white">
                        {{ $label }}
                    </span>
                    <span class="mt-0.5 block text-sm text-gray-600 dark:text-gray-400">
                        {{ __("filament/pages/record-emails.fields.tier_requested.descriptions.{$value}") }}
                    </span>
                </span>

                <input
                    type="radio"
                    name="{{ $statePath }}"
                    value="{{ $value }}"
                    {{ $applyStateBindingModifiers('wire:model') }}="{{ $statePath }}"
                    class="fi-radio-input mt-1 shrink-0"
                />
            </label>
        @endforeach
    </div>
</x-dynamic-component>

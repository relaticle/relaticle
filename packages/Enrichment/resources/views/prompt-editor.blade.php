@php
    $statePath = $getStatePath();
    $isDisabled = $isDisabled();
    $variables = $getVariablesWithIcons();
    $placeholder = $getPlaceholder();
    $editorHash = md5((string) json_encode([$placeholder, $variables]));
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        wire:key="{{ $getKey() }}-{{ $isDisabled ? 'disabled' : 'enabled' }}-{{ $editorHash }}"
        wire:ignore.self
        x-data="enrichmentPromptEditor({
            state: $wire.{!! $applyStateBindingModifiers("\$entangle('{$statePath}')") !!},
            variables: @js($variables),
            placeholder: @js($placeholder),
            texts: @js($getTexts()),
            disabled: @js($isDisabled),
        })"
        class="fi-prompt-editor-field"
        data-prompt-editor
    >
        <x-filament::input.wrapper :disabled="$isDisabled" :valid="! $errors->has($statePath)" class="fi-prompt-editor">
            <div wire:ignore x-ref="editor" id="{{ $getId() }}" class="fi-prompt-editor-content"></div>
            <div class="fi-prompt-editor-bar">
                <button
                    type="button"
                    class="fi-prompt-editor-use"
                    x-on:mousedown.prevent
                    x-on:click="useVariable()"
                    @disabled($isDisabled)
                    data-use-variable-trigger
                >
                    <x-filament::icon icon="lucide-variable" />
                    {{ __('enrichment::enrichment.autofill.use_variable') }}
                </button>
            </div>
        </x-filament::input.wrapper>
        <div wire:ignore x-ref="layer"></div>
    </div>
</x-dynamic-component>

{{-- One field row of the docked single-record card.

     Expects: $row (display row), $isEditable, $isEditing, $stepId, plus the leave-out
     flags $isExcludable / $isExcluded and $clamp. The label column is fixed so values
     align down the card, and a change renders as old -> new.

     The x leaves the attribute out of the write: an excluded field is simply not
     written, and the required identity field has no x. --}}
@php
    $isExcludable = $isExcludable ?? false;
    $isExcluded = $isExcluded ?? false;
    $clamp = $clamp ?? true;
    $refLinks = $refLinks ?? [];
@endphp
<div class="chat-field group/field">
    @php($attributeIcon = \Relaticle\Chat\Support\AttributeIcon::path((string) ($row[\Relaticle\Chat\Support\AttributeIcon::KEY] ?? '')))
    <span @class(['chat-field-label', 'line-through opacity-60' => $isExcluded])>
        @if ($attributeIcon !== null)
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="chat-field-icon" aria-hidden="true" data-attribute-icon>
                <path stroke-linecap="round" stroke-linejoin="round" d="{{ $attributeIcon }}"></path>
            </svg>
        @endif{{ $row['label'] ?? '' }}
    </span>

    @if ($isEditing)
        {{-- Filament loads field scripts lazily, so the editor grows after it mounts.
             Following its size keeps the editor and its Save button inside the scroller. --}}
        <div
            class="w-full min-w-0"
            x-data="{ observer: null, destroy() { this.observer?.disconnect() } }"
            x-init="observer = new ResizeObserver(() => $el.scrollIntoView({ block: 'nearest' })); observer.observe($el)"
        >
            {{ $this->form }}

            @error('field')
                <p class="mt-1 text-xs text-red-600 dark:text-red-400">{{ $message }}</p>
            @enderror

            <div class="mt-2 flex items-center gap-1">
                <x-chat::button variant="primary" wire:click="saveField" wire:loading.attr="disabled" wire:target="saveField">
                    {{ __('Save') }}
                </x-chat::button>

                <x-chat::button wire:click="cancelField">
                    {{ __('Cancel') }}
                </x-chat::button>
            </div>
        </div>
    @else
        <span @class([
            'flex min-w-0 flex-1 items-start gap-1.5',
            'line-through opacity-60' => $isExcluded,
        ])>
            <span class="chat-field-value">
                @include('chat::livewire.chat.partials._dock-value', ['row' => $row, 'clampable' => $clamp, 'refLinks' => $refLinks])
            </span>

            @if ($isEditable)
                <button
                    type="button"
                    wire:click="editField(@js($row['code'] ?? ''), @js($stepId))"
                    class="chat-icon-button size-8 focus-visible:opacity-100 pointer-fine:sm:opacity-0 pointer-fine:sm:group-hover/field:opacity-100"
                    aria-label="{{ __('Edit :field', ['field' => $row['label'] ?? '']) }}"
                >
                    <x-lucide-square-pen class="h-3.5 w-3.5" aria-hidden="true" />
                </button>
            @endif
        </span>

        @if ($isExcludable)
            <button
                type="button"
                wire:click="toggleField(@js($row['code'] ?? ''))"
                @class([
                    'chat-icon-button size-8 focus-visible:opacity-100 pointer-fine:sm:opacity-0 pointer-fine:sm:group-hover/field:opacity-100 [&>svg]:size-4' => ! $isExcluded,
                    'chat-link inline-flex min-h-8 shrink-0 items-center px-1.5 text-xs text-primary-600 dark:text-primary-400' => $isExcluded,
                ])
                aria-label="{{ $isExcluded ? __('Keep :field', ['field' => $row['label'] ?? '']) : __('Leave out :field', ['field' => $row['label'] ?? '']) }}"
            >
                @if ($isExcluded)
                    {{ __('Keep') }}
                @else
                    <x-lucide-x class="h-3.5 w-3.5" aria-hidden="true" />
                @endif
            </button>
        @endif
    @endif
</div>

{{-- One field row of the docked single-record card.

     Expects: $row (from ProposalDockView::singleRows()), $stepId and $clamp. The label column is fixed so values
     align down the card, and a change renders as old -> new.

     The x leaves the attribute out of the write: an excluded field is simply not
     written, and the required identity field has no x. --}}
<div class="chat-field group/field">
    <span @class(['chat-field-label', 'line-through opacity-60' => ($row['isLeftOut'] ?? false)])>
        <x-chat::attribute-icon :name="$row[\Relaticle\Chat\Support\AttributeIcon::KEY] ?? null" class="chat-field-icon" />{{ $row['label'] ?? '' }}
    </span>

    @if ($row['isOpen'] ?? false)
        {{-- Filament loads field scripts lazily, so the editor grows after it mounts.
             Following its size keeps the editor and its Save button inside the scroller. --}}
        <div
            class="chat-field-editor w-full min-w-0"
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
            'chat-field-main flex min-w-0 flex-1 items-start gap-1.5',
            'line-through opacity-60' => ($row['isLeftOut'] ?? false),
        ])>
            <span class="chat-field-value">
                @include('chat::livewire.chat.partials._dock-value', ['row' => $row, 'clampable' => $clamp ?? true])
            </span>
        </span>

        @if ($row['canEdit'])
            <button
                type="button"
                wire:click="editField(@js($row['code'] ?? ''), @js($stepId))"
                class="chat-icon-button pointer-fine:-ms-1.5 pointer-fine:size-8 focus-visible:opacity-100 pointer-fine:sm:opacity-0 pointer-fine:sm:group-hover/field:opacity-100"
                aria-label="{{ __('Edit :field', ['field' => $row['label'] ?? '']) }}"
            >
                <x-lucide-square-pen class="h-3.5 w-3.5" aria-hidden="true" />
            </button>
        @endif

        @if ($row['canLeaveOut'] ?? false)
            <button
                type="button"
                wire:click="toggleField(@js($row['code'] ?? ''))"
                @class([
                    'chat-icon-button pointer-fine:size-8 focus-visible:opacity-100 pointer-fine:sm:opacity-0 pointer-fine:sm:group-hover/field:opacity-100 [&>svg]:size-4' => ! ($row['isLeftOut'] ?? false),
                    'chat-link inline-flex min-h-8 pointer-coarse:min-h-11 shrink-0 items-center px-1.5 text-xs text-primary-600 dark:text-primary-400' => ($row['isLeftOut'] ?? false),
                ])
                aria-label="{{ ($row['isLeftOut'] ?? false) ? __('Keep :field', ['field' => $row['label'] ?? '']) : __('Leave out :field', ['field' => $row['label'] ?? '']) }}"
            >
                @if ($row['isLeftOut'] ?? false)
                    {{ __('Keep') }}
                @else
                    <x-lucide-x class="h-3.5 w-3.5" aria-hidden="true" />
                @endif
            </button>
        @endif
    @endif
</div>

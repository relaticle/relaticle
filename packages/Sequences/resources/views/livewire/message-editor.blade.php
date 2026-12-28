<div data-message-editor x-on:keydown.escape.stop>
    <div class="grid gap-x-3 gap-y-1 pb-3 text-sm sm:grid-cols-[3.5rem_minmax(0,1fr)]">
        @if ($prepared->replyTo === null)
            <label for="subject-{{ $messageId }}" class="sequence-hint self-center">{{ __('sequences::delivery.subject') }}</label>
            <x-filament::input.wrapper :valid="! $errors->has('subject')">
                <x-filament::input id="subject-{{ $messageId }}" data-edit-subject wire:model="steps.{{ $stepId }}.subject" maxlength="255" x-on:keydown.enter.prevent="$wire.save()" />
            </x-filament::input.wrapper>
        @else
            <span class="sequence-hint leading-5">{{ __('sequences::delivery.subject') }}</span>
            <p data-locked-subject class="leading-5 font-medium wrap-anywhere">{{ $prepared->subject }}
                <span class="sequence-hint block font-normal leading-5">{{ __('sequences::delivery.edit_subject_locked') }}</span>
            </p>
        @endif
    </div>
    <div data-sequence-field="body" class="border-t border-gray-100 text-sm dark:border-white/10" x-on:click.outside="linking = null"
        x-load x-load-src="{{ Vite::asset('packages/Sequences/resources/js/sequence-editor.js') }}"
        x-data="sequenceField({
            step: @js($stepId), field: 'body', rich: true, media: {}, autofocus: 'end',
            placeholder: @js(__('sequences::variables.body_placeholder')), texts: { label: @js(__('sequences::variables.body')) },
        })">
        <div x-ref="editor" wire:ignore class="min-h-12 pt-3 pb-1"></div>
        <div data-message-ending class="sequence-text pt-2 pb-1 text-gray-500 pointer-coarse:text-base dark:text-gray-400">{!! $links->shown($prepared->endingForMember()) !!}</div>
        <div class="sequence-tools">
            <div>
                @include('sequences::components.format-tools')
            </div>
        </div>
        @include('sequences::components.link-form', ['id' => $messageId])
    </div>
    <x-sequences::files :files="$prepared->attachments" :links="$links" class="pb-3" />
    @if ($errors->any())
        <p role="alert" data-edit-error class="pb-3 text-sm text-danger-600 dark:text-danger-400">{{ $errors->first() }}</p>
    @endif
    <div class="flex flex-wrap items-center justify-end gap-2 border-t border-gray-100 pt-3 dark:border-white/10">
        <p class="sequence-hint min-w-0 flex-1 basis-56 leading-5 text-pretty max-sm:basis-full" id="edit-hint-{{ $messageId }}">{{ __('sequences::delivery.edit_hint') }}</p>
        <x-filament::button type="button" size="sm" color="gray" data-cancel-edit wire:click="$parent.edit(null)" wire:loading.attr="disabled">{{ __('sequences::work.cancel') }}</x-filament::button>
        <x-filament::button type="button" size="sm" data-save-edit wire:click="save" wire:loading.attr="disabled" aria-describedby="edit-hint-{{ $messageId }}">{{ __('sequences::delivery.edit_save') }}</x-filament::button>
    </div>
</div>

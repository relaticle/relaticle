<form hidden x-bind:hidden="!linking" data-link-form x-on:submit.prevent="applyLink()" x-on:keydown.escape.stop.prevent="closeLink()"
    class="flex w-full flex-wrap items-center gap-2 border-t border-gray-100 py-2 text-xs text-gray-600 dark:border-white/10 dark:text-gray-300">
    <label class="flex min-w-0 grow basis-56 items-center gap-2">
        <span class="shrink-0">{{ __('sequences::mail.compose.link_address') }}</span>
        <x-filament::input.wrapper class="min-w-0 grow">
            <x-filament::input type="text" inputmode="url" autocapitalize="none" autocomplete="off" x-ref="address" aria-describedby="link-{{ $id }}"
                x-bind:value="linking?.address" x-bind:aria-invalid="linking?.wrong ? 'true' : 'false'" x-on:input.stop="linking.address = $event.target.value; linking.wrong = false" />
        </x-filament::input.wrapper>
    </label>
    <x-filament::button type="submit" size="sm" data-apply-link wire:target="applyLink">{{ __('sequences::mail.compose.link_apply') }}</x-filament::button>
    <x-filament::button type="button" size="sm" color="gray" data-remove-link wire:target="removeLink" x-show="marks.link" x-on:click="removeLink()">{{ __('sequences::mail.compose.link_remove') }}</x-filament::button>
    <p id="link-{{ $id }}" role="alert" class="w-full font-medium text-danger-600 empty:hidden dark:text-danger-400" x-text="linking?.wrong ? @js(__('sequences::mail.compose.link_invalid')) : ''"></p>
</form>

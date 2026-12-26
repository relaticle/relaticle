{{-- The run of a sequence its owner can no longer see: that it exists, and the way to stop it. --}}
<div data-step-controls data-own-hidden-run tabindex="-1" class="flex min-w-0 flex-col gap-2 text-sm wrap-anywhere" x-data="{ confirming: false }"
    x-on:step-updated="confirming = false; $el.focus({ preventScroll: true })">
    <p class="flex items-start gap-1.5 font-medium">
        <x-filament::icon icon="lucide-send-horizontal" class="mt-0.5 size-4 shrink-0 text-gray-500 dark:text-gray-400" />
        {{ __('sequences::library.own_hidden_run') }}
    </p>
    @if ($canStop)
        <p class="text-gray-600 dark:text-gray-400">{{ __('sequences::library.own_hidden_run_hint') }}</p>
        <div x-bind:hidden="confirming">
            <x-filament::button type="button" size="sm" color="gray" icon="lucide-circle-stop" data-stop-run
                x-on:click="confirming = true; $nextTick(() => $refs.reason.focus())">{{ __('sequences::work.stopped') }}</x-filament::button>
        </div>
        <div hidden x-bind:hidden="! confirming" class="flex flex-wrap items-end justify-end gap-2 rounded-lg bg-gray-50 p-3 dark:bg-white/5" x-on:keydown.escape.stop.prevent="confirming = false">
            <label class="min-w-0 flex-1 basis-56">
                <span class="sequence-hint mb-1 block font-medium">{{ __('sequences::work.reason') }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input data-run-reason x-ref="reason" wire:model="reason" maxlength="255" x-on:keydown.enter.prevent.stop="$refs.confirm.click()" />
                </x-filament::input.wrapper>
            </label>
            <x-filament::button type="button" size="sm" color="gray" x-on:click="confirming = false">{{ __('sequences::work.cancel') }}</x-filament::button>
            <x-filament::button type="button" size="sm" color="danger" data-confirm-step x-ref="confirm" wire:loading.attr="disabled"
                x-on:click="$wire.apply('stopped').catch(() => {})">{{ __('sequences::work.stopped') }}</x-filament::button>
        </div>
    @endif
    @foreach (['reason', 'stale'] as $field)
        @error($field)<p role="alert" class="text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
    @endforeach
</div>

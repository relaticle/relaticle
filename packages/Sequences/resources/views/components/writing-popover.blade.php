@if ($part === 'trigger')
    <button type="button" data-open-writing="{{ $id }}:{{ $field }}" x-show="!preview" x-on:mousedown.prevent x-on:click="openWriting('{{ $id }}', '{{ $field }}')"
        aria-haspopup="dialog" x-bind:aria-expanded="writing.key === '{{ $id }}:{{ $field }}' ? 'true' : 'false'"
        class="sequence-tool"
        @unless ($labelled) aria-label="{{ __('sequences::writing.open') }}" @endunless title="{{ __('sequences::writing.open_hint') }}">
        <x-filament::icon icon="lucide-sparkles" /> @if ($labelled) {{ __('sequences::writing.open') }} @endif
    </button>
@else
    <div hidden x-bind:hidden="writing.key !== '{{ $id }}:{{ $field }}'" data-writing-popover="{{ $id }}:{{ $field }}" x-bind:data-writing-state="writing.state"
        role="dialog" aria-label="{{ __('sequences::writing.title') }}"
        x-on:keydown.escape.prevent.stop="closeWriting()" x-on:input.stop x-on:focusout.stop="$event.relatedTarget && !$el.contains($event.relatedTarget) && closeWriting(false)"
        class="popover-surface absolute inset-x-0 top-full z-20 mt-1 overflow-hidden rounded-menu text-sm font-normal">
        <div class="space-y-2 p-3">
            <p x-show="writing.state === 'no_credits'" data-wording-no-credits role="status" class="flex items-start gap-2 text-warning-700 dark:text-warning-400">
                <x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0" />{{ __('sequences::writing.no_credits') }}
            </p>
            <label x-show="writing.state !== 'no_credits'" class="block">
                <span class="mb-1 block text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::writing.instruction') }}</span>
                <x-filament::input.wrapper>
                    <x-filament::input type="text" data-wording-instruction x-model="writing.instruction" maxlength="500" x-bind:disabled="writing.state === 'pending'"
                        x-on:keydown.enter.prevent="askWording()" :placeholder="__('sequences::writing.instruction_placeholder')" />
                </x-filament::input.wrapper>
            </label>
            <p x-show="writing.state === 'pending'" role="status" data-wording-pending class="flex items-center gap-2 text-gray-600 dark:text-gray-300">
                <x-filament::loading-indicator class="size-4" />{{ __('sequences::writing.pending') }}
            </p>
            <div x-show="writing.state === 'ready'">
                <p class="mb-1 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::writing.result') }}</p>
                <div data-wording-result tabindex="0" x-text="writing.text"
                    class="max-h-56 overflow-y-auto rounded-md border border-gray-200 bg-gray-50 p-2 whitespace-pre-wrap wrap-anywhere dark:border-white/10 dark:bg-white/5"></div>
            </div>
            <p x-show="writing.state === 'failed'" role="alert" data-wording-failed class="text-danger-600 dark:text-danger-400">{{ __('sequences::writing.failed') }}</p>
            <p x-show="writing.state === 'rate_limited'" role="alert" data-wording-rate-limited class="text-warning-700 dark:text-warning-400">{{ __('sequences::writing.rate_limited') }}</p>
            <p x-show="writing.state === 'too_long'" role="alert" data-wording-too-long class="text-warning-700 dark:text-warning-400">{{ __('sequences::writing.too_long', ['max' => Illuminate\Support\Number::format(Relaticle\Sequences\Data\WordingRequest::TEXT_MAX_LENGTH, locale: app()->getLocale())]) }}</p>
            <p x-show="writing.state === 'stale'" role="alert" data-wording-stale class="text-warning-700 dark:text-warning-400">{{ __('sequences::writing.stale') }}</p>
        </div>
        <div data-writing-bar class="flex flex-wrap items-center justify-end gap-2 border-t border-gray-100 bg-gray-50/80 px-3 py-2 dark:border-white/10 dark:bg-white/5">
            <span x-show="writing.state !== 'no_credits'" class="me-auto text-xs text-gray-500 max-sm:w-full dark:text-gray-400">{{ __('sequences::writing.hint') }}</span>
            <button type="button" data-cancel-wording class="fi-filter-ghost fi-set" x-on:click="closeWriting()">{{ __('sequences::writing.cancel') }}</button>
            <button type="button" data-ask-wording class="fi-filter-ghost fi-set" x-show="writing.state !== 'no_credits'"
                x-bind:disabled="writing.state === 'pending' || !writing.instruction.trim()" x-on:click="askWording()"
                x-text="['ready', 'failed', 'stale', 'rate_limited', 'too_long'].includes(writing.state) ? @js(__('sequences::writing.again')) : @js(__('sequences::writing.ask'))"></button>
            <x-filament::button type="button" size="sm" data-insert-wording x-show="writing.state === 'ready'" x-on:click="insertWording()">{{ __('sequences::writing.insert') }}</x-filament::button>
        </div>
    </div>
@endif

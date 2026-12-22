@php
    $state = $mail['state'];
    $time = $mail['sendsAt']->setTimezone($zone)->translatedFormat('D j M Y, H:i').' · '.str_replace('_', ' ', $zone);
    $alert = in_array($state, ['failed', 'uncertain'], true);
@endphp

<section data-message-review="{{ $state }}" aria-labelledby="message-{{ $mail['id'] }}"
    class="mb-3 rounded-xl border bg-white p-3 dark:bg-gray-900 {{ $alert ? 'border-warning-300 dark:border-warning-400/40' : 'border-gray-200 dark:border-white/10' }}">
    <div class="flex flex-wrap items-center gap-2">
        <h3 id="message-{{ $mail['id'] }}" class="me-auto flex items-center gap-2 font-medium">
            <x-filament::icon icon="lucide-mail" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::delivery.heading') }}
        </h3>
        @if ($state !== 'review')
        <span data-message-state class="flex items-center gap-1 rounded-md bg-gray-100 px-2 py-0.5 text-xs font-medium dark:bg-white/10">
            <x-filament::icon :icon="match ($state) { 'queued' => 'lucide-clock-3', 'sending' => 'lucide-send', 'cancelled' => 'lucide-circle-x', default => 'lucide-circle-alert' }" class="size-3.5 shrink-0" />
            {{ __('sequences::delivery.state_'.$state) }}
        </span>
        @endif
    </div>
    <dl class="mt-2 divide-y divide-gray-100 dark:divide-white/10">
        <div class="chat-field">
            <dt class="chat-field-label">{{ __('sequences::delivery.from') }}</dt>
            <dd class="chat-field-value wrap-anywhere" data-message-sender>{{ $mail['sender'] }}</dd>
        </div>
        <div class="chat-field">
            <dt class="chat-field-label">{{ __('sequences::delivery.to') }}</dt>
            <dd class="chat-field-value wrap-anywhere" data-message-recipient>{{ $mail['recipient'] }}</dd>
        </div>
        @if (in_array($state, ['review', 'queued'], true))
            <div class="chat-field">
                <dt class="chat-field-label">{{ __('sequences::delivery.sends') }}</dt>
                <dd class="chat-field-value" data-message-schedule>{{ __('sequences::delivery.'.($state === 'review' ? 'sends_after' : 'sends_at'), ['time' => $time]) }}</dd>
            </div>
        @endif
        <div class="chat-field">
            <dt class="chat-field-label">{{ __('sequences::delivery.subject') }}</dt>
            <dd class="chat-field-value wrap-anywhere font-medium" data-message-subject>{{ $mail['subject'] }}</dd>
        </div>
    </dl>
    <div data-message-body class="sequence-text mt-2 rounded-lg border border-gray-200 p-3 wrap-anywhere dark:border-white/10">{!! $mail['body'] !!}</div>
    @if ($mail['error'])
        <p data-message-error class="mt-2 flex items-start gap-2 text-warning-700 wrap-anywhere dark:text-warning-400">
            <x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0" />
            <span><span class="font-medium">{{ __('sequences::delivery.error') }}:</span> {{ $mail['error'] }}</span>
        </p>
    @endif
    @error('message')<p role="alert" data-message-refused class="mt-2 font-medium text-danger-600 dark:text-danger-400">{{ $message }}</p>@enderror
    @if ($state === 'review')
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::delivery.review_hint') }}</p>
        <div class="mt-2 flex flex-wrap items-center gap-2">
            @if ($mail['canApprove'])
                <x-filament::button size="sm" icon="lucide-send" data-approve-message wire:loading.attr="disabled"
                    wire:click="approve('{{ $enrollment->id }}', '{{ $mail['id'] }}', '{{ $mail['revision'] }}')">
                    {{ __('sequences::delivery.approve') }}
                </x-filament::button>
            @elseif ($enrollment->owner_id !== auth()->id())
                <p data-approve-owner>{{ __('sequences::delivery.review_owner', ['name' => $members[$enrollment->owner_id] ?? __('sequences::sequences.former_member')]) }}</p>
            @endif
        </div>
    @elseif ($state === 'uncertain')
        @if ($mail['canSettle'])
            <div data-settle-message x-data="{ marking: false }" class="mt-2 space-y-2"
                x-on:keydown.escape="if (marking) { $event.stopPropagation(); $event.preventDefault(); marking = false; $refs.mark.querySelector('button').focus() }">
                <div class="flex flex-wrap items-center gap-2">
                    <span x-ref="mark">
                        <x-filament::button type="button" size="sm" data-mark-sent x-bind:aria-expanded="marking"
                            x-on:click="marking = !marking; if (marking) $nextTick(() => $refs.sentAt.focus())">{{ __('sequences::delivery.mark_sent') }}</x-filament::button>
                    </span>
                    <x-filament::button type="button" size="sm" color="gray" data-resend-message wire:loading.attr="disabled"
                        wire:click="settle('{{ $enrollment->id }}', '{{ $mail['id'] }}', 'resend')"
                        wire:confirm="{{ __('sequences::delivery.resend_hint') }}">{{ __('sequences::delivery.resend') }}</x-filament::button>
                    <span class="text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::delivery.stop_hint') }}</span>
                </div>
                <form hidden x-bind:hidden="!marking" class="flex flex-wrap items-end gap-2"
                    wire:submit="settle('{{ $enrollment->id }}', '{{ $mail['id'] }}', 'sent', $refs.sentAt.value)">
                    <label class="text-xs">
                        <span class="mb-1 block font-medium">{{ __('sequences::delivery.sent_at') }} · {{ str_replace('_', ' ', $zone) }}</span>
                        <input type="datetime-local" x-ref="sentAt" data-sent-at required max="{{ now()->setTimezone($zone)->format('Y-m-d\TH:i') }}"
                            value="{{ now()->setTimezone($zone)->format('Y-m-d\TH:i') }}" class="h-8 rounded-lg border border-gray-300 bg-transparent px-2 text-sm dark:border-white/20" />
                    </label>
                    <x-filament::button type="submit" size="sm" data-confirm-sent wire:loading.attr="disabled">{{ __('sequences::work.confirm') }}</x-filament::button>
                    <x-filament::button type="button" size="sm" color="gray" x-on:click="marking = false; $refs.mark.querySelector('button').focus()">{{ __('sequences::work.cancel') }}</x-filament::button>
                    <p class="basis-full text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::delivery.mark_sent_hint') }}</p>
                </form>
            </div>
        @else
            <p class="mt-2">{{ __('sequences::delivery.settle_owner') }}</p>
        @endif
    @else
        <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::delivery.'.$state.'_hint') }}</p>
    @endif
</section>

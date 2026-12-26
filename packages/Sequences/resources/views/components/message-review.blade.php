@use('Relaticle\Sequences\Data\StepFiles')

@php
    $state = $mail['state'];
    $time = $mail['sendsAt']->setTimezone($zone)->translatedFormat('D '.__('formats.php.date_time')).' ('.str_replace('_', ' ', $zone).')';
    $alert = in_array($state, ['failed', 'uncertain'], true);
    $editing = $mail['canApprove'] && $editing === $mail['id'];
@endphp

<section data-message-review="{{ $state }}" aria-labelledby="message-{{ $mail['id'] }}"
    class="min-w-0 p-4 wrap-anywhere">
    <div class="flex flex-wrap items-center gap-2 border-b border-gray-100 pb-3 dark:border-white/10">
        <h3 id="message-{{ $mail['id'] }}" class="me-auto flex items-center gap-2 font-medium">
            <x-filament::icon icon="lucide-mail" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::delivery.heading') }}
        </h3>
        @if ($mail['edited'])
            <x-filament::badge data-message-edited class="shrink-0" color="gray" icon="lucide-pencil">{{ __('sequences::delivery.edited') }}</x-filament::badge>
        @endif
        @if ($state !== 'review')
            <x-filament::badge data-message-state class="shrink-0" :color="$alert ? 'warning' : 'gray'"
                :icon="match ($state) { 'queued' => 'lucide-clock-3', 'sending' => 'lucide-send', 'cancelled' => 'lucide-circle-x', default => 'lucide-circle-alert' }">
                {{ __('sequences::delivery.state_'.$state) }}
            </x-filament::badge>
        @endif
    </div>
    <dl class="my-3 grid grid-cols-[minmax(3.5rem,auto)_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm leading-5">
        <dt class="sequence-hint leading-5">{{ __('sequences::delivery.from') }}</dt>
        <dd data-message-sender>{{ $mail['sender'] }}</dd>
        <dt class="sequence-hint leading-5">{{ __('sequences::delivery.to') }}</dt>
        <dd data-message-recipient class="font-medium">{{ $mail['recipient'] }}</dd>
        @if (in_array($state, ['review', 'queued'], true))
            <dt class="sequence-hint leading-5">{{ __('sequences::delivery.sends') }}</dt>
            <dd data-message-schedule>{{ __('sequences::delivery.'.($state === 'review' ? 'sends_after' : 'sends_at'), ['time' => $time]) }}</dd>
        @endif
        @unless ($editing)
            <dt class="sequence-hint leading-5">{{ __('sequences::delivery.subject') }}</dt>
            <dd data-message-subject class="font-medium">
                {{ $mail['subject'] }}
                @if ($mail['newConversation'])<span data-new-conversation class="sequence-hint block leading-5">{{ $mail['newConversation'] }}</span>@endif
            </dd>
        @endunless
    </dl>
    @if ($editing)
        <livewire:sequences.message-editor :enrollment-id="$enrollment->id" :message-id="$mail['id']" :key="'edit-'.$mail['id']" />
    @else
        <div data-message-body class="sequence-text border-y border-gray-100 py-3 wrap-anywhere dark:border-white/10">{!! $mail['body'] !!}</div>
        <x-sequences::files :files="$mail['attachments']" :links="StepFiles::ofRun($enrollment->id)" class="pt-3" />
    @endif
    @if ($mail['error'])
        <p data-message-error role="status" class="mt-3 flex items-start gap-2 rounded-lg bg-warning-50 px-3 py-2 text-warning-800 dark:bg-warning-400/10 dark:text-warning-300">
            <x-filament::icon icon="lucide-circle-alert" class="mt-0.5 size-4 shrink-0" />
            <span><span class="font-medium">{{ __('sequences::delivery.error') }}:</span> {{ $mail['error'] }}</span>
        </p>
    @endif
    @if ($state === 'review' && ! $editing)
        <div class="mt-3 flex flex-wrap items-center justify-end gap-2">
            <p class="sequence-hint min-w-0 flex-1 basis-56 leading-5 max-sm:basis-full" id="review-hint-{{ $mail['id'] }}">{{ __('sequences::delivery.review_hint') }}</p>
            @if ($mail['canApprove'])
                <x-filament::button size="sm" color="gray" icon="lucide-pencil" data-edit-message wire:loading.attr="disabled" wire:click="edit('{{ $mail['id'] }}')">{{ __('sequences::delivery.edit') }}</x-filament::button>
                <x-filament::button size="sm" icon="lucide-send" data-approve-message wire:loading.attr="disabled" aria-describedby="review-hint-{{ $mail['id'] }}"
                    wire:click="approve('{{ $enrollment->id }}', '{{ $mail['id'] }}', '{{ $mail['revision'] }}')">
                    {{ __('sequences::delivery.approve') }}
                </x-filament::button>
            @elseif ($enrollment->owner_id !== auth()->id())
                <p data-approve-owner>{{ __('sequences::delivery.review_owner', ['name' => $members[$enrollment->owner_id] ?? __('sequences::sequences.former_member')]) }}</p>
            @endif
        </div>
    @elseif ($state === 'uncertain')
        @if ($mail['canSettle'])
            <div data-settle-message x-data="{ marking: false }" class="mt-3 space-y-3"
                x-on:keydown.escape="if (marking) { $event.stopPropagation(); $event.preventDefault(); marking = false; $refs.mark.querySelector('button').focus() }">
                <div class="flex flex-wrap items-center gap-2">
                    <span x-ref="mark">
                        <x-filament::button type="button" size="sm" data-mark-sent x-bind:aria-expanded="marking"
                            x-on:click="marking = !marking; if (marking) $nextTick(() => $refs.sentAt.focus())">{{ __('sequences::delivery.mark_sent') }}</x-filament::button>
                    </span>
                    <x-filament::button type="button" size="sm" color="gray" data-resend-message wire:loading.attr="disabled"
                        wire:click="settle('{{ $enrollment->id }}', '{{ $mail['id'] }}', 'resend')"
                        wire:confirm="{{ __('sequences::delivery.resend_hint') }}">{{ __('sequences::delivery.resend') }}</x-filament::button>
                    <span class="sequence-hint">{{ __('sequences::delivery.stop_hint', ['menu' => __('sequences::work.menu'), 'stop' => __('sequences::work.stopped')]) }}</span>
                </div>
                <form hidden x-bind:hidden="!marking" class="flex flex-wrap items-end gap-2 max-sm:justify-end"
                    wire:submit="settle('{{ $enrollment->id }}', '{{ $mail['id'] }}', 'sent', $refs.sentAt.value)">
                    <label class="min-w-0 max-w-full text-xs max-sm:basis-full">
                        <span class="mb-1 block font-medium">{{ __('sequences::delivery.sent_at') }} · {{ str_replace('_', ' ', $zone) }}</span>
                        <input type="datetime-local" x-ref="sentAt" data-sent-at required max="{{ now()->setTimezone($zone)->format('Y-m-d\TH:i') }}"
                            value="{{ now()->setTimezone($zone)->format('Y-m-d\TH:i') }}" class="h-9 min-w-0 max-w-full rounded-lg max-sm:w-full pointer-coarse:h-11 pointer-coarse:text-base border border-gray-300 bg-transparent px-2 text-sm focus-visible:outline-2 focus-visible:outline-primary-500 dark:border-white/20" />
                    </label>
                    <x-filament::button type="button" size="sm" color="gray" x-on:click="marking = false; $refs.mark.querySelector('button').focus()">{{ __('sequences::work.cancel') }}</x-filament::button>
                    <x-filament::button type="submit" size="sm" data-confirm-sent wire:loading.attr="disabled">{{ __('sequences::work.confirm') }}</x-filament::button>
                    <p class="basis-full text-xs text-gray-500 dark:text-gray-400">{{ __('sequences::delivery.mark_sent_hint') }}</p>
                </form>
            </div>
        @else
            <p class="mt-2">{{ __('sequences::delivery.settle_owner') }}</p>
        @endif
    @elseif ($state !== 'review')
        <p class="sequence-hint mt-3">{{ __('sequences::delivery.'.$state.'_hint') }}</p>
    @endif
</section>

@use('Relaticle\Sequences\Data\StepFiles')

@php
    $state = $mail['state'];
    $alert = in_array($state, ['failed', 'uncertain'], true);
    $time = $mail['sendsAt']->isFuture() ? $mail['sendsAt']->setTimezone($zone)->translatedFormat('D '.__('formats.php.date_time')).' ('.str_replace('_', ' ', $zone).')' : null;
    $schedule = match (true) {
        $mail['canApprove'] => $time ? __('sequences::delivery.sends_after', ['time' => $time]) : __('sequences::delivery.sends_soon'),
        $state === 'queued' => $time ? __('sequences::delivery.sends_at', ['time' => $time]) : __('sequences::delivery.sends_next'),
        default => null,
    };
@endphp

<section data-message-review="{{ $state }}" aria-labelledby="message-{{ $mail['id'] }}"
    class="min-w-0 p-4 wrap-anywhere">
    <div class="flex flex-wrap items-center gap-2 border-b border-gray-100 pb-3 dark:border-white/10">
        <h3 id="message-{{ $mail['id'] }}" class="me-auto flex items-center gap-2 font-medium">
            <x-filament::icon icon="lucide-mail" class="size-4 shrink-0 text-gray-500 dark:text-gray-400" />{{ __('sequences::delivery.heading') }}
        </h3>
        @if ($mail['edited'])
            <x-filament::badge data-message-edited class="-my-0.5 shrink-0" color="gray" icon="lucide-pencil">{{ __('sequences::delivery.edited') }}</x-filament::badge>
        @endif
        @if ($state !== 'review')
            <x-filament::badge data-message-state class="-my-0.5 shrink-0" :color="$alert ? 'warning' : 'gray'"
                :icon="match ($state) { 'queued' => 'lucide-clock-3', 'sending' => 'lucide-send', 'cancelled' => 'lucide-circle-x', default => 'lucide-circle-alert' }">
                {{ __('sequences::delivery.state_'.$state) }}
            </x-filament::badge>
        @endif
    </div>
    @if ($mail['error'])
        <x-sequences::notice data-message-error icon="lucide-circle-alert" class="mt-3">
            <span><span class="font-medium">{{ __('sequences::delivery.error') }}:</span> {{ $mail['error'] }}</span>
        </x-sequences::notice>
    @endif
    <dl @class(['mt-3 grid grid-cols-[3.5rem_minmax(0,1fr)] gap-x-3 gap-y-1 text-sm leading-5', $editing ? 'mb-2' : 'mb-3'])>
        <dt class="sequence-hint leading-5">{{ __('sequences::delivery.from') }}</dt>
        <dd data-message-sender>{{ $mail['sender'] }}</dd>
        <dt class="sequence-hint leading-5">{{ __('sequences::delivery.to') }}</dt>
        <dd data-message-recipient class="font-medium">{{ $mail['recipient'] }}</dd>
        @if ($schedule)
            <dt class="sequence-hint leading-5">{{ __('sequences::delivery.sends') }}</dt>
            <dd data-message-schedule class="text-pretty">{{ $schedule }}</dd>
        @endif
        @unless ($editing)
            <dt class="sequence-hint leading-5">{{ __('sequences::delivery.subject') }}</dt>
            <dd data-message-subject class="font-medium">
                {{ $mail['subject'] }}
                @if ($mail['newConversation'])<span data-new-conversation class="sequence-hint block font-normal leading-5">{{ $mail['newConversation'] }}</span>@endif
            </dd>
        @endunless
    </dl>
    @if ($editing)
        <livewire:sequences.message-editor :enrollment-id="$enrollment->id" :message-id="$mail['id']" :key="'edit-'.$mail['id']" />
    @else
        <div data-message-body class="sequence-text border-t border-gray-100 pt-3 wrap-anywhere dark:border-white/10">{!! $mail['body'] !!}</div>
        <x-sequences::files :files="$mail['attachments']" :links="StepFiles::ofRun($enrollment->id)" class="pt-3" />
    @endif
    @if ($state === 'review' && $progress['canResolve'] && $progress['hold']?->changes && ! $progress['hold']->edit)
        <p data-held-hint class="sequence-hint mt-3 border-t border-gray-100 pt-3 leading-5 text-pretty dark:border-white/10">{{ __('sequences::delivery.held_hint') }}</p>
    @elseif (in_array($state, ['queued', 'sending', 'cancelled'], true) || ($state === 'failed' && ! $mail['error']))
        <p class="sequence-hint mt-3 border-t border-gray-100 pt-3 leading-5 text-pretty dark:border-white/10">{{ __('sequences::delivery.'.$state.'_hint') }}</p>
    @endif
</section>

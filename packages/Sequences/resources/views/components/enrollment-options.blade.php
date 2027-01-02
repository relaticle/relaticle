@props(['version', 'mailbox', 'choices', 'closed', 'last', 'rows' => false, 'fixed' => false])

{{-- What holds for everyone in this enrollment. `rows` puts each choice on its own line, `fixed` shows what was chosen. --}}
@php($row = $rows ? 'sequence-gutter flex min-h-12 items-center justify-between gap-3 py-1.5' : 'flex min-w-0 items-center gap-2 max-sm:contents')
@php($hint = $rows && ! $fixed ? 'sequence-hint w-22 shrink-0' : 'sequence-hint shrink-0')
<div data-enrollment-options {{ $attributes->class(['shrink-0', 'divide-y divide-gray-100 dark:divide-white/10' => $rows, 'sequence-gutter flex flex-wrap items-center gap-x-6 gap-y-2 border-b border-gray-200 py-2 max-sm:grid max-sm:grid-cols-[auto_minmax(0,1fr)] max-sm:gap-x-4 dark:border-white/10 max-sm:[&>p]:col-span-2' => ! $rows]) }}>
    @if ($fixed ? $mailbox : array_filter($choices))
        <div data-send-from class="{{ $row }}">
            <span id="send-from" class="{{ $hint }}">{{ __('sequences::bulk.send_from') }}</span>
            @if ($fixed)
                <span class="truncate font-medium" title="{{ $mailbox->email_address }}">{{ $mailbox->email_address }}</span>
            @else
                <x-sequences::mailbox-choice :$choices :$mailbox :class="$rows ? 'flex-1' : 'max-w-72 max-sm:max-w-none'" />
            @endif
        </div>
    @endif
    @if ($fixed)
        <div class="{{ $row }}">
            <span class="{{ $hint }}">{{ __('sequences::bulk.start_on') }}</span>
            <span class="font-medium">{{ $fixed }}</span>
        </div>
    @else
        <label class="{{ $row }}">
            <span class="{{ $hint }}">{{ __('sequences::bulk.start_on') }}</span>
            <x-filament::input.wrapper :class="$rows ? 'min-w-0 flex-1' : 'w-40 max-sm:w-full'">
                <x-filament::input type="date" data-starts-on wire:model.live.change="startsOn" min="{{ today($version?->definition->timezone)->toDateString() }}" />
            </x-filament::input.wrapper>
        </label>
        @php($holder = array_column($choices['teammates'], 'name', 'id')[$mailbox?->id] ?? null)
        @if ($holder)
            <p data-mailbox-holder role="status" @class(['sequence-hint', 'sequence-gutter py-3' => $rows])>{{ __('sequences::mail.mailbox.theirs', ['name' => $holder]) }}</p>
        @endif
        @if ($closed)
            <p data-no-sending role="status" @class(['text-xs text-warning-700 dark:text-warning-400', 'sequence-gutter py-3' => $rows])>{{ $holder ? __('sequences::mail.mailbox.no_room', ['name' => $holder]) : __('sequences::bulk.no_sending') }}</p>
        @elseif ($last)
            <p data-last-email role="status" @class(['sequence-hint', 'sequence-gutter py-3' => $rows])>{{ __('sequences::bulk.last_email', ['date' => $last->translatedFormat('D, '.__('formats.php.date'))]) }}</p>
        @endif
    @endif
</div>

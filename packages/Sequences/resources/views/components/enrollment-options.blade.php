@props(['version', 'mailbox', 'closed', 'last', 'rows' => false, 'fixed' => false])

{{-- What holds for everyone in this enrollment. `rows` puts each choice on its own line, `fixed` shows what was chosen. --}}
@php($row = $rows ? 'sequence-gutter flex min-h-12 items-center justify-between gap-4 py-1.5' : 'flex min-w-0 items-center gap-2 max-sm:justify-between')
<div data-enrollment-options {{ $attributes->class(['shrink-0', 'divide-y divide-gray-100 dark:divide-white/10' => $rows, 'sequence-gutter flex flex-wrap items-center gap-x-6 gap-y-2 border-b border-gray-200 py-2 max-sm:flex-col max-sm:items-stretch dark:border-white/10' => ! $rows]) }}>
    @if ($mailbox)
        {{-- The mailbox choice (components/mailbox-choice.blade.php) replaces this address. --}}
        <div data-send-from class="{{ $row }}">
            <span class="sequence-hint shrink-0">{{ __('sequences::bulk.send_from') }}</span>
            <span class="truncate font-medium" title="{{ $mailbox->email_address }}">{{ $mailbox->email_address }}</span>
        </div>
    @endif
    @if ($fixed)
        <div class="{{ $row }}">
            <span class="sequence-hint shrink-0">{{ __('sequences::bulk.start_on') }}</span>
            <span class="font-medium">{{ $fixed }}</span>
        </div>
    @else
        <label class="{{ $row }}">
            <span class="sequence-hint shrink-0">{{ __('sequences::bulk.start_on') }}</span>
            <x-filament::input.wrapper class="w-40">
                <x-filament::input type="date" data-starts-on wire:model.live.change="startsOn" min="{{ today($version?->definition->timezone)->toDateString() }}" />
            </x-filament::input.wrapper>
        </label>
        @if ($closed)
            <p data-no-sending role="status" @class(['text-xs text-warning-700 dark:text-warning-400', 'sequence-gutter py-3' => $rows])>{{ __('sequences::bulk.no_sending') }}</p>
        @elseif ($last)
            <p data-last-email role="status" @class(['sequence-hint', 'sequence-gutter py-3' => $rows])>{{ __('sequences::bulk.last_email', ['date' => $last->translatedFormat('D, '.__('formats.php.date'))]) }}</p>
        @endif
    @endif
</div>

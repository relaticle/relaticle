@use('Relaticle\Sequences\Models\Enrollment')

@php([$open, $decisions] = [$runs[$sequence->id] ?? 0, ($undecided[$sequence->id] ?? 0) + ($proposals[$sequence->id] ?? 0)])

<div data-library-runs @class(['flex min-h-5 items-center gap-x-2 whitespace-nowrap', 'text-xs font-normal text-gray-500 dark:text-gray-400' => $display !== 'table'])>
    <span @class(['tabular-nums', 'text-gray-500 dark:text-gray-400' => ! $open])>{{ $display === 'table' ? $open : trans_choice('sequences::sequences.open_runs', $open) }}</span>
    @if ($decisions)
        @php($link = auth()->user()->can('update', $sequence))
        <{{ $link ? 'a' : 'span' }} data-undecided title="{{ trans_choice('sequences::sequences.undecided', $decisions) }}" @if ($link) wire:navigate href="{{ $editorUrl($sequence, 'recipients', Enrollment::DECISION) }}" @endif
            @class(['relative flex min-w-0 items-center gap-1 rounded text-xs font-medium text-warning-700 dark:text-warning-400', 'max-sm:-m-1.5 max-sm:p-1.5' => $display === 'table', 'hover:underline focus-visible:outline-2 focus-visible:outline-primary-600' => $link])>
            <x-filament::icon icon="lucide-circle-alert" class="size-3.5 shrink-0" />
            <span @class(['truncate', 'max-sm:sr-only' => $display === 'table'])>{{ trans_choice('sequences::sequences.undecided', $decisions) }}</span>
        </{{ $link ? 'a' : 'span' }}>
    @endif
</div>

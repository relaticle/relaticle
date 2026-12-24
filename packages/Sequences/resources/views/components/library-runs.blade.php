@use('Relaticle\Sequences\Models\Enrollment')

@php([$open, $decisions] = [$runs[$sequence->id] ?? 0, ($undecided[$sequence->id] ?? 0) + ($proposals[$sequence->id] ?? 0)])

<div data-library-runs @class(['flex min-h-5 items-center gap-x-2', 'flex-wrap justify-between text-xs font-medium text-gray-700 dark:text-gray-200' => $display !== 'table'])>
    <span @class(['tabular-nums', 'font-normal text-gray-500 dark:text-gray-400' => ! $open])>{{ $display === 'table' ? $open : trans_choice('sequences::sequences.open_runs', $open) }}</span>
    @if ($decisions)
        @php($link = auth()->user()->can('update', $sequence))
        <{{ $link ? 'a' : 'span' }} data-undecided title="{{ trans_choice('sequences::sequences.undecided', $decisions) }}" @if ($link) wire:navigate href="{{ $editorUrl($sequence, 'recipients', Enrollment::DECISION) }}" @endif
            @class(['relative flex min-w-0 items-center gap-1 rounded text-xs font-medium text-warning-700 dark:text-warning-400', 'hover:underline focus-visible:outline-2 focus-visible:outline-primary-600 pointer-coarse:min-h-9 z-1' => $link])>
            <x-filament::icon icon="lucide-circle-alert" class="size-3.5 shrink-0" />
            <span @class(['truncate' => $display === 'table'])>{{ trans_choice('sequences::sequences.undecided', $decisions) }}</span>
        </{{ $link ? 'a' : 'span' }}>
    @endif
</div>

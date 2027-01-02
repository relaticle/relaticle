@use('Relaticle\Sequences\Models\Enrollment')

@php([$open, $waiting] = [$sequence->in_progress, $decisions[$sequence->id] ?? 0])

<div data-library-runs @class(['flex min-h-5 items-center gap-x-2' => $display !== 'row', 'flex-wrap justify-between' => $display === 'cards', 'contents' => $display === 'row', 'text-xs font-medium text-gray-700 dark:text-gray-200' => $display !== 'table'])>
    <span @if ($display === 'row' && ! $open) hidden @endif @class(['tabular-nums', 'font-normal text-gray-500 dark:text-gray-400' => ! $open])>{{ $display === 'table' ? $open : trans_choice('sequences::sequences.open_runs', $open) }}</span>
    @if ($waiting)
        <a data-undecided title="{{ trans_choice('sequences::sequences.undecided', $waiting) }}" wire:navigate href="{{ $editorUrl($sequence, 'recipients', Enrollment::DECISION) }}"
            class="relative z-1 flex min-w-0 items-center gap-1 rounded text-xs font-medium text-warning-700 hover:underline focus-visible:outline-2 focus-visible:outline-primary-600 dark:text-warning-400 pointer-coarse:after:absolute pointer-coarse:after:-inset-x-2 pointer-coarse:after:-inset-y-3">
            <x-filament::icon icon="lucide-circle-alert" class="size-3.5 shrink-0" />
            <span @class(['truncate' => $display === 'table'])>{{ trans_choice('sequences::sequences.undecided', $waiting) }}</span>
        </a>
    @endif
</div>

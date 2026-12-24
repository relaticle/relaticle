@can('update', $sequence)
    <a wire:navigate href="{{ $editorUrl($sequence) }}" data-open-sequence id="sequence-{{ $sequence->id }}" title="{{ $sequence->name }}"
        @class(['wrap-anywhere text-gray-950 dark:text-white', 'line-clamp-2 text-base leading-6 font-semibold after:absolute after:inset-0 after:rounded-xl focus-visible:after:outline-2 focus-visible:after:outline-primary-500' => $display !== 'table', 'font-medium hover:underline focus-visible:outline-2 focus-visible:outline-primary-500 sm:truncate' => $display === 'table'])>
        {{ $sequence->name }}
    </a>
@else
    <span @class(['wrap-anywhere', 'line-clamp-2 text-base leading-6 font-semibold' => $display !== 'table', 'font-medium sm:truncate' => $display === 'table']) title="{{ $sequence->name }}">{{ $sequence->name }}</span>
@endcan

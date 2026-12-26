<a wire:navigate href="{{ $editorUrl($sequence) }}" data-open-sequence id="sequence-{{ $sequence->id }}" title="{{ $sequence->name }}"
    @class(['text-gray-950 dark:text-white', 'line-clamp-2 wrap-anywhere text-base leading-6 font-semibold outline-none after:absolute after:inset-0 after:rounded-xl focus-visible:after:outline-2 focus-visible:after:outline-primary-500' => $display !== 'table', 'block truncate font-medium hover:underline focus-visible:outline-2 focus-visible:outline-primary-500 max-sm:text-base/6' => $display === 'table'])>
    {{ $sequence->name }}
</a>

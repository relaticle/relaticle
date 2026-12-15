<div class="group/value relative inline-flex min-w-0 items-center rounded py-0.5 transition-colors hover:bg-gray-100 dark:hover:bg-gray-700">
    <a
        href="{{ $entry['href'] }}"
        @if ($entry['external'])
            target="_blank"
            rel="noopener noreferrer"
        @endif
        title="{{ $entry['label'] }}"
        x-on:click.stop
        class="block max-w-full truncate text-sm text-primary-600 underline decoration-gray-300 decoration-1 underline-offset-2 dark:text-primary-400 dark:decoration-gray-600"
    >{{ $entry['label'] }}</a>
    <button
        type="button"
        x-on:click.stop="copyToClipboard(@js($entry['copy']), {{ $copyKey }}, $event)"
        aria-label="{{ __('custom-attributes::custom-attributes.values.copy', ['value' => $entry['label']]) }}"
        class="absolute right-0 top-1/2 -translate-y-1/2 rounded-r bg-gradient-to-r from-gray-100/90 via-gray-100/100 to-gray-100 py-0.5 pl-2 pr-1 opacity-0 transition-opacity duration-300 focus:opacity-100 focus:outline-none focus:ring-2 focus:ring-primary-500 focus:ring-offset-1 group-hover/value:opacity-100 dark:from-gray-700/0 dark:via-gray-700/70 dark:to-gray-700"
    >
        <x-filament::icon icon="lucide-copy" x-show="copiedIndex !== {{ $copyKey }}" class="{{ $iconSize }} text-primary-500" aria-hidden="true" />
        <x-filament::icon icon="lucide-check" x-show="copiedIndex === {{ $copyKey }}" x-cloak class="{{ $iconSize }} text-green-500" aria-hidden="true" />
    </button>
</div>

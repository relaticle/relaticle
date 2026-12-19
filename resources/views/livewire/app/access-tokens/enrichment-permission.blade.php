<span class="inline-flex items-center gap-1.5">
    {{ __('access-tokens.permissions.enrichment') }}
    <span
        role="img"
        tabindex="0"
        aria-label="{{ __('access-tokens.permissions.enrichment_description') }} {{ $requires }}"
        x-tooltip="{ content: $el.getAttribute('aria-label'), theme: $store.theme, hideOnClick: false }"
        x-on:click.prevent
        class="cursor-help text-gray-500 dark:text-gray-400"
    >
        <x-filament::icon icon="lucide-info" class="size-4" />
    </span>
</span>

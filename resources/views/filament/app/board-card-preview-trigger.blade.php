<x-filament::icon-button
    icon="lucide-panel-right"
    color="gray"
    size="xs"
    :label="__('filament/record-page.actions.open_preview')"
    :tooltip="__('filament/record-page.actions.open_preview')"
    x-data="{ opening: false }"
    x-bind:aria-busy="opening"
    x-on:click.stop="opening = true; Promise.resolve({{ $open }}).finally(() => opening = false)"
    class="fi-board-card-preview-trigger"
/>

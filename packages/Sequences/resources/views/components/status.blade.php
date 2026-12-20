<x-filament::badge size="sm" class="shrink-0" :color="$sequence->enabled ? 'success' : ($sequence->published_version_id ? 'gray' : 'primary')">
    {{ $sequence->published_version_id ? __('sequences::editor.'.($sequence->enabled ? 'enabled' : 'disabled')) : __('sequences::sequences.draft') }}
</x-filament::badge>

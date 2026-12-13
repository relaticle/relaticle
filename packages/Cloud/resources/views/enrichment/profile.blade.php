{{ implode(' · ', array_filter([$suggestion->name, $suggestion->title, $suggestion->company])) ?: $suggestion->url }}
<br>
<x-filament::link :href="$suggestion->url" target="_blank" rel="noreferrer noopener" icon="lucide-external-link" icon-position="after">
    {{ __('cloud::enrichment.open') }}
</x-filament::link>

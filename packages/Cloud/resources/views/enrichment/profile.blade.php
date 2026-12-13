<span class="flex items-start gap-3">
    @if ($portrait)
        <x-filament::avatar :src="$portrait" class="shrink-0 object-cover" />
    @else
        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400" aria-hidden="true">
            <x-filament::icon icon="lucide-user" class="size-4" />
        </span>
    @endif
    <span class="min-w-0 wrap-anywhere">
        <span class="block font-semibold">{{ $suggestion->name ?? $suggestion->url }}</span>
        <span class="block font-normal">{{ implode(' · ', array_filter([$suggestion->title, $suggestion->company])) }}</span>
        <span class="block font-normal text-gray-600 dark:text-gray-400">{{ implode(' ', $suggestion->evidence) }}</span>
        <x-filament::link :href="$suggestion->url" target="_blank" rel="noreferrer noopener" icon="lucide-external-link" icon-position="after">
            {{ __('cloud::enrichment.open') }}
        </x-filament::link>
    </span>
</span>

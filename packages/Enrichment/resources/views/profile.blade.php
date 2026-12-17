@php
    $url = data_get($candidate, 'values.linkedin');
@endphp
<span class="flex items-start gap-3">
    <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-gray-100 text-gray-500 dark:bg-white/5 dark:text-gray-400" aria-hidden="true">
        <x-filament::icon icon="lucide-user" class="size-4" />
    </span>
    <span class="min-w-0 wrap-anywhere">
        <span class="block font-semibold">{{ data_get($candidate, 'profile.name') ?? $url }}</span>
        <span class="block font-normal">{{ implode(' · ', array_filter([data_get($candidate, 'profile.title'), data_get($candidate, 'profile.company')])) }}</span>
        <span class="block font-normal text-gray-600 dark:text-gray-400">{{ implode(' ', data_get($candidate, 'evidence', [])) }}</span>
        <x-filament::link :href="$url" target="_blank" rel="noreferrer noopener" icon="lucide-external-link" icon-position="after">
            {{ __('enrichment::enrichment.open') }}
        </x-filament::link>
    </span>
</span>

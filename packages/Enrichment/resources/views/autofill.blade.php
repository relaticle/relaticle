<ul class="divide-y divide-gray-200 text-sm dark:divide-white/10" data-autofill-items>
    @foreach ($items as $item)
        <li class="flex flex-col gap-1 py-2" wire:key="autofill-{{ $loop->index }}" data-autofill-item>
            <span class="flex items-center justify-between gap-3">
                <span class="font-medium text-gray-950 dark:text-white">{{ $item['name'] }}</span>
                <span class="text-gray-600 dark:text-gray-400">
                    @if ($item['level'] !== null)
                        <span class="flex items-center gap-1.5" data-autofill-confidence="{{ $item['level'] }}">
                            <span class="size-2 shrink-0 rounded-full" data-confidence-level="{{ $item['level'] }}"></span>
                            {{ __('custom-attributes::custom-attributes.confidence.title') }}:
                            {{ __('custom-attributes::custom-attributes.confidence.'.$item['level']) }}
                        </span>
                    @elseif (! $item['filled'])
                        {{ __('enrichment::enrichment.autofill.never') }}
                    @endif
                </span>
            </span>
            @if ($item['reasoning'] !== null && $item['reasoning'] !== '')
                <span class="text-gray-600 dark:text-gray-400" data-autofill-reasoning>{{ $item['reasoning'] }}</span>
            @endif
            @if ($item['sources'] !== [])
                <span class="flex flex-wrap gap-x-3 gap-y-1">
                    <span class="text-gray-600 dark:text-gray-400">{{ __('enrichment::enrichment.autofill.sources') }}</span>
                    @foreach ($item['sources'] as $source)
                        <x-filament::link :href="$source" target="_blank" rel="noreferrer noopener" icon="lucide-external-link" icon-position="after" data-autofill-source>
                            {{ parse_url($source, PHP_URL_HOST) ?: $source }}
                        </x-filament::link>
                    @endforeach
                </span>
            @endif
        </li>
    @endforeach
</ul>

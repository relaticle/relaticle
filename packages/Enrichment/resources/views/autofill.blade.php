<ul class="divide-y divide-gray-200 text-sm dark:divide-white/10" data-autofill-items>
    @foreach ($items as $item)
        <li class="flex flex-col gap-1 py-2" wire:key="autofill-{{ $loop->index }}" data-autofill-item>
            <span class="flex items-center justify-between gap-3">
                <span class="font-medium text-gray-950 dark:text-white">{{ $item['name'] }}</span>
                <span class="text-gray-600 dark:text-gray-400">
                    @if($item['confidence'] !== null)
                        <span data-autofill-confidence>{{ __('enrichment::enrichment.autofill.confidence', ['percent' => $item['confidence']]) }}</span>
                    @else
                        {{ __('enrichment::enrichment.autofill.never') }}
                    @endif
                </span>
            </span>
            @if($item['sources'] !== [])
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

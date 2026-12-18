<x-filament-panels::page>
    <x-filament::tabs>
        @foreach ($kinds as $tab)
            <x-filament::tabs.item
                :active="$current === $tab"
                wire:click="$set('kind', '{{ $tab->value }}')"
                wire:key="enrichment-kind-{{ $tab->value }}"
            >
                {{ $tab->label() }}
            </x-filament::tabs.item>
        @endforeach
    </x-filament::tabs>

    @if ($reviews === [])
        <x-filament::empty-state
            icon="lucide-inbox"
            icon-color="gray"
            :heading="__('enrichment::enrichment.page.empty')"
            :description="__('enrichment::enrichment.page.empty_description')"
        />
    @else
        <x-filament::section :heading="__('enrichment::enrichment.page.review').' ('.$total.')'">
            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach ($reviews as $review)
                    <li wire:key="enrichment-review-{{ $review['id'] }}" class="flex flex-col gap-3 py-4 first:pt-0 last:pb-0">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            @if ($review['url'])
                                <x-filament::link :href="$review['url']" class="min-w-0 font-semibold wrap-anywhere">
                                    {{ $review['name'] }}
                                </x-filament::link>
                            @else
                                <span class="min-w-0 font-semibold wrap-anywhere">{{ $review['name'] }}</span>
                            @endif
                            {{ ($this->dismissAction)(['id' => $review['id']]) }}
                        </div>

                        @if ($review['notice'])
                            <p class="text-sm text-gray-600 dark:text-gray-400">{{ $review['notice'] }}</p>
                        @endif

                        @foreach ($review['candidates'] as $candidate)
                            <div wire:key="enrichment-candidate-{{ $candidate['id'] }}" class="flex items-start justify-between gap-4 rounded-lg border border-gray-200 p-3 text-sm max-sm:flex-col dark:border-white/10">
                                @include('enrichment::profile', ['candidate' => $candidate])
                                <div class="shrink-0">
                                    {{ ($this->saveAction)(['id' => $review['id'], 'candidate' => $candidate['id']]) }}
                                </div>
                            </div>
                        @endforeach
                    </li>
                @endforeach
            </ul>

            @if ($page > 1 || $hasMore)
                <div class="mt-4 flex justify-end gap-2">
                    @if ($page > 1)
                        <x-filament::button color="gray" size="sm" wire:click="$set('reviewPage', {{ $page - 1 }})">
                            {{ __('enrichment::enrichment.page.previous') }}
                        </x-filament::button>
                    @endif
                    @if ($hasMore)
                        <x-filament::button color="gray" size="sm" wire:click="$set('reviewPage', {{ $page + 1 }})">
                            {{ __('enrichment::enrichment.page.next') }}
                        </x-filament::button>
                    @endif
                </div>
            @endif
        </x-filament::section>
    @endif

    @if ($fields !== [])
        <x-filament::section
            :heading="__('enrichment::enrichment.page.fields')"
            :description="__('enrichment::enrichment.page.fields_description')"
        >
            <ul class="divide-y divide-gray-200 dark:divide-white/10">
                @foreach ($fields as $value => $field)
                    <li wire:key="enrichment-field-{{ $value }}" class="flex min-h-10 items-center justify-between gap-3 py-2 first:pt-0 last:pb-0">
                        <span class="min-w-0 text-sm font-medium wrap-anywhere">{{ $field['label'] }}</span>
                        @if ($field['attribute'] !== null)
                            <span class="shrink-0 text-sm text-gray-600 dark:text-gray-400">
                                {{ __('enrichment::enrichment.page.mapped', ['name' => $field['attribute']]) }}
                            </span>
                        @else
                            <div class="shrink-0">
                                {{ ($this->addAttributeAction)(['field' => $value]) }}
                            </div>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-filament::section>
    @endif
</x-filament-panels::page>

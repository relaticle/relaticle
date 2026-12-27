<x-filament-panels::page>
    <div class="fi-phone-page">
        @foreach ($groups as $group => $items)
            @continue($items === [])

            <section aria-labelledby="settings-group-{{ $loop->index }}">
                <h2 id="settings-group-{{ $loop->index }}" class="fi-phone-section-heading">{{ $group }}</h2>
                <ul class="fi-phone-list">
                    @foreach ($items as $item)
                        <li>
                            <a {{ \Filament\Support\generate_href_html($item->getUrl()) }} class="fi-phone-row">
                                <x-filament::icon :icon="$item->getIcon()" class="fi-phone-row-icon" />
                                <span class="fi-phone-row-body">{{ $item->getLabel() }}</span>
                                <x-filament::icon icon="lucide-chevron-right" class="fi-phone-row-chevron" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endforeach
    </div>
</x-filament-panels::page>

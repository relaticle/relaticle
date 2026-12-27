<x-filament-panels::page>
    <div class="fi-phone-page">
        <ul class="fi-phone-list">
            @foreach ($destinations as $destination)
                <li>
                    <a {{ \Filament\Support\generate_href_html($destination['url']) }} class="fi-phone-row">
                        <x-filament::icon :icon="$destination['icon']" class="fi-phone-row-icon" />
                        <span class="fi-phone-row-body">{{ $destination['label'] }}</span>
                        @if ($destination['count'] !== null)
                            <span class="fi-phone-row-end tabular-nums">{{ \Illuminate\Support\Number::format($destination['count']) }}</span>
                        @endif
                        <x-filament::icon icon="lucide-chevron-right" class="fi-phone-row-chevron" />
                    </a>
                </li>
            @endforeach
        </ul>

        @livewire('app.favorites-sidebar-nav', ['isInline' => true], key('favorites-inline'))

        @if ($recentRecords->isNotEmpty())
            <section aria-labelledby="recent-records">
                <h2 id="recent-records" class="fi-phone-section-heading">{{ __('filament/panel.phone.recent') }}</h2>
                <ul class="fi-phone-list">
                    @foreach ($recentRecords as $record)
                        <li>@include('filament.app.phone-record-row', ['record' => $record])</li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
</x-filament-panels::page>

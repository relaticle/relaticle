@php
    $assistant = (string) config('chat.assistant_name');
    $query = trim($search);
@endphp

<x-filament-panels::page>
    <div class="fi-phone-page">
        <div role="search" class="fi-phone-search">
            <x-filament::icon icon="lucide-search" class="fi-phone-search-icon" />
            <input
                type="search"
                inputmode="search"
                enterkeyhint="search"
                autocomplete="off"
                maxlength="1000"
                wire:model.live.debounce.250ms="search"
                x-data
                x-ref="input"
                x-init="$nextTick(() => $el.focus({ preventScroll: true }))"
                placeholder="{{ __('filament/panel.phone.search_records') }}"
                aria-label="{{ __('filament/panel.phone.search_records') }}"
                class="fi-phone-search-input"
            />
            @if ($isSearching)
                <button
                    type="button"
                    wire:click="$set('search', '')"
                    x-data
                    x-on:click="$el.parentElement.querySelector('input').focus()"
                    aria-label="{{ __('filament/panel.phone.clear') }}"
                    class="fi-phone-bar-btn"
                >
                    <x-filament::icon icon="lucide-x" />
                </button>
            @endif
        </div>

        @if ($isSearching)
            <a {{ \Filament\Support\generate_href_html(\App\Filament\Pages\ChatConversation::getUrl(['prompt' => $query])) }} class="fi-phone-row">
                <x-filament::icon icon="lucide-messages-square" class="fi-phone-row-icon" />
                <span class="fi-phone-row-body truncate">{{ __('filament/panel.phone.ask', ['name' => $assistant, 'query' => $query]) }}</span>
                <x-filament::icon icon="lucide-chevron-right" class="fi-phone-row-chevron" />
            </a>

            <div aria-live="polite">
                @forelse ($groups as $group => $results)
                    <section wire:key="group-{{ $group }}">
                        <h2 class="fi-phone-section-heading">{{ \Illuminate\Support\Str::ucfirst($group) }}</h2>
                        <ul class="fi-phone-list">
                            @foreach ($results as $result)
                                @if ($record = $foundRecords->get($result->url))
                                    <li wire:key="result-{{ $result->url }}">@include('filament.app.phone-record-row', ['record' => $record, 'isGrouped' => true])</li>
                                    @continue
                                @endif
                                @php($entity = resolve(\App\Support\CanonicalRecordUrl::class)->parse($result->url)['entity'] ?? null)
                                <li wire:key="result-{{ $result->url }}">
                                    <a {{ \Filament\Support\generate_href_html($result->url) }} class="fi-phone-row">
                                        <span class="fi-phone-row-body">
                                            {{ $result->title instanceof \Illuminate\Contracts\Support\Htmlable ? $result->title : new \App\Filament\Components\RecordChip($result->title, iconPath: $entity?->iconPath(), size: 'md') }}
                                            @if ($result->details !== [])
                                                <span class="fi-phone-row-detail">{{ collect($result->details)->filter()->implode(' · ') }}</span>
                                            @endif
                                        </span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @empty
                    <p class="fi-phone-empty">{{ __('filament/panel.phone.none', ['query' => $query, 'name' => $assistant]) }}</p>
                @endforelse
            </div>
        @elseif ($recentRecords->isNotEmpty())
            <section aria-labelledby="recent-records">
                <h2 id="recent-records" class="fi-phone-section-heading">{{ __('filament/panel.phone.recent') }}</h2>
                <ul class="fi-phone-list">
                    @foreach ($recentRecords as $record)
                        <li>@include('filament.app.phone-record-row', ['record' => $record])</li>
                    @endforeach
                </ul>
            </section>
        @else
            <p class="fi-phone-empty">{{ __('filament/panel.phone.hint') }}</p>
        @endif
    </div>
</x-filament-panels::page>

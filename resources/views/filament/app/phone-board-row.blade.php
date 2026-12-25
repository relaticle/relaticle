@php
    $record = $item['model'];
    $row = $this->phoneRow($record);
    $url = $record instanceof \App\Models\Opportunity
        ? resolve(\App\Support\CanonicalRecordUrl::class)->build(\App\Enums\CrmEntity::Opportunity, $item['id'], filament()->getTenant())
        : null;
    $tag = match (true) {
        $url !== null => 'a',
        $row['canUpdate'] => 'button',
        default => 'div',
    };
@endphp

<div class="fi-phone-deal" wire:key="phone-card-{{ $section['key'] }}-{{ $item['id'] }}" data-phone-card="{{ $item['id'] }}" x-bind:aria-busy="moving === {{ Js::from($item['id']) }}">
    <{{ $tag }}
        class="fi-phone-deal-open"
        @if ($tag === 'a') {{ \Filament\Support\generate_href_html($url) }} @endif
        @if ($tag === 'button') type="button" x-on:click="$wire.mountAction('edit', {}, { recordKey: {{ Js::from($item['id']) }} })" @endif
    >
        <span class="fi-phone-deal-title">{{ $item['title'] }}</span>
        @if ($stage || $row['details'] !== [])
            <span class="fi-phone-deal-details">
                @if ($stage)
                    <span>@if ($stage['dot'])<span class="fi-phone-stage-dot" style="{{ $stage['dot'] }}"></span>@endif{{ $stage['name'] }}</span>
                @endif
                @foreach ($row['details'] as $detail)
                    <span @class(['fi-phone-late' => $detail['late']])>{{ $detail['text'] }}</span>
                @endforeach
            </span>
        @endif
        @if ($row['end'])
            <span @class(['fi-phone-deal-end', 'fi-phone-late' => $row['end']['late']])>
                @if ($row['end']['label'])
                    <span class="sr-only">{{ $row['end']['label'] }}</span>
                @endif
                <span @if ($row['end']['label']) aria-hidden="true" @endif>{{ $row['end']['text'] }}</span>
            </span>
        @endif
    </{{ $tag }}>

    @if ($row['canUpdate'] || $row['canDelete'])
        <button
            type="button"
            class="fi-phone-deal-more"
            aria-haspopup="dialog"
            aria-label="{{ __('filament/pages/boards.phone.row_actions', ['name' => $item['title']]) }}"
            x-on:click="openRow($el, {{ Js::from(['id' => $item['id'], 'title' => $item['title'], 'column' => (string) $item['column'], 'canUpdate' => $row['canUpdate'], 'canDelete' => $row['canDelete']]) }})"
        >
            <x-filament::icon icon="lucide-ellipsis-vertical" />
        </button>
    @endif
</div>

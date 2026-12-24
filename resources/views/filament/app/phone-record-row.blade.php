@php
    $entity = \App\Enums\CrmEntity::tryFromModel($record);
    $company = $record instanceof \App\Models\Company ? null : $record->company?->name;
    $end = $company ?? (($isGrouped ?? false) ? null : $entity->label());
@endphp

<a
    {{ \Filament\Support\generate_href_html(resolve(\App\Support\CanonicalRecordUrl::class)->build($entity, (string) $record->getKey(), filament()->getTenant())) }}
    class="fi-phone-row"
>
    <span class="fi-phone-row-body">
        {{ \App\Filament\Components\RecordChip::forRecord($record, (string) $record->getAttribute($entity->titleColumn()), 'md') }}
    </span>
    @if ($end)
        <span class="fi-phone-row-end">{{ $end }}</span>
    @endif
</a>

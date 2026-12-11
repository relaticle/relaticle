{{-- The links are written in the order the chips are left in, so that order needs an
     affordance a keyboard can reach. --}}
<template x-if="allowMultiple && selectedRecords.length > 1">
    <span class="fi-cf-record-chip-move flex items-center">
        <button
            type="button"
            x-on:click.stop="moveRecord(record.id, -1)"
            x-on:keydown.enter.stop.prevent="moveRecord(record.id, -1)"
            x-on:keydown.space.stop.prevent="moveRecord(record.id, -1)"
            :disabled="isDisabled || index === 0"
            :aria-label="@js(__('custom-attributes::custom-attributes.record.move_up', ['record' => ':record'])).replace(':record', record.label)"
            class="fi-linked-records-remove disabled:pointer-events-none disabled:opacity-40"
        >
            <x-filament::icon icon="lucide-chevron-up" />
        </button>

        <button
            type="button"
            x-on:click.stop="moveRecord(record.id, 1)"
            x-on:keydown.enter.stop.prevent="moveRecord(record.id, 1)"
            x-on:keydown.space.stop.prevent="moveRecord(record.id, 1)"
            :disabled="isDisabled || index === selectedRecords.length - 1"
            :aria-label="@js(__('custom-attributes::custom-attributes.record.move_down', ['record' => ':record'])).replace(':record', record.label)"
            class="fi-linked-records-remove disabled:pointer-events-none disabled:opacity-40"
        >
            <x-filament::icon icon="lucide-chevron-down" />
        </button>
    </span>
</template>

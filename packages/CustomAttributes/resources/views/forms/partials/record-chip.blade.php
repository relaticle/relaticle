<span
    class="fi-linked-records-chip fi-cf-record-chip"
    :title="record.provenance"
    :data-provenance="record.provenance"
>
    <span class="flex min-w-0 items-center gap-1.5">
        <template x-if="record.avatar">
            <img :src="record.avatar" :class="record.avatarShape || 'rounded-full'" class="size-4 shrink-0 object-cover" alt="" />
        </template>
        @if ($fallbackIcon)
            <template x-if="!record.avatar">
                <span data-record-icon class="flex size-4 shrink-0 items-center justify-center text-gray-600 dark:text-gray-300">
                    <x-filament::icon :icon="$fallbackIcon" class="size-3" />
                </span>
            </template>
        @endif
        <span class="truncate" x-text="record.label"></span>
    </span>

    @include('custom-attributes::forms.partials.record-move-buttons')

    <button
        type="button"
        x-on:click.stop="removeRecord(record.id)"
        :aria-label="@js(__('custom-attributes::custom-attributes.record.remove', ['record' => ':record'])).replace(':record', record.label)"
        :disabled="isDisabled"
        class="fi-linked-records-remove"
    >
        <x-filament::icon icon="lucide-x" />
    </button>
</span>

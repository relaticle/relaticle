{{-- Read-tool `record_card` display block. Expects the Alpine scope var
     `block`: {block, title, type, url, fields[]}.

     The heading uses the same block header as the records table and the plan:
     the record type's glyph, then the title, linked when the record can open.
     The field rows reuse _proposal-field.blade.php verbatim, so a record card
     and a proposal card never disagree about how a field looks; that partial
     reads the scope var `field`, which the loop below binds.

     Surface: the solid data-block tier (see _block-records-table). --}}
<div
    :data-block="block.block"
    class="chat-block"
>
    <div class="chat-block-header group/header">
        <template x-if="window.ChatModules.recordChipIcon(block.type)">
            <span class="chat-block-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75">
                    <path stroke-linecap="round" stroke-linejoin="round" :d="window.ChatModules.recordChipIcon(block.type)"></path>
                </svg>
            </span>
        </template>

        <template x-if="block.url">
            <a class="chat-block-title flex flex-1 items-center justify-between gap-2" data-record-title :data-record-type="block.type" :href="block.url">
                <span class="truncate" x-text="block.title"></span>
                <x-lucide-arrow-up-right class="size-3.5 shrink-0 text-gray-400 transition-colors group-hover/header:text-gray-700 dark:text-gray-500 dark:group-hover/header:text-gray-200" aria-hidden="true" />
            </a>
        </template>

        <template x-if="!block.url">
            <span class="chat-block-title" data-record-title :data-record-type="block.type" x-text="block.title"></span>
        </template>
    </div>

    <template x-if="Array.isArray(block.fields) && block.fields.length > 0">
        <div class="divide-y divide-[var(--border-subtle)]">
            <template x-for="(field, fieldIdx) in block.fields" :key="fieldIdx">
                <div class="px-4 py-0" data-record-field-row>
                    @include('chat::livewire.chat.partials._proposal-field')
                </div>
            </template>
        </div>
    </template>

    <template x-if="!(Array.isArray(block.fields) && block.fields.length > 0)">
        <p class="px-4 py-3 text-xs text-gray-500 dark:text-gray-400">{{ __('No fields to show.') }}</p>
    </template>
</div>

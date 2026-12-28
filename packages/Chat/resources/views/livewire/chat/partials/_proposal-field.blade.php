{{-- One field row of a record card, drawn like the pending card's _dock-field and _dock-value.
     Expects the Alpine scope var `field`: {label, value?|new?, old?, type?, values?, icon?, attribute_icon?} --}}
<div class="chat-field">
    <span class="chat-field-label">
        <template x-if="window.ATTRIBUTE_ICONS?.[field.attribute_icon]">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="chat-field-icon" aria-hidden="true" data-attribute-icon>
                <path stroke-linecap="round" stroke-linejoin="round" :d="window.ATTRIBUTE_ICONS[field.attribute_icon]"></path>
            </svg>
        </template><span x-text="field.label"></span>
    </span>

    <span class="chat-field-value">
        <span class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
            <template x-if="field.old">
                <span
                    :class="field.type === 'badges' ? 'chat-chip chat-chip-old' : 'chat-value-old'"
                    x-text="field.old"
                ></span>
            </template>

            <span class="flex min-w-0 max-w-full items-center gap-x-1.5">
                <template x-if="field.old && ((field.new ?? field.value ?? '') !== '' || (Array.isArray(field.values) && field.values.length > 0))">
                    <x-lucide-arrow-right class="chat-value-arrow" aria-hidden="true" />
                </template>

                <span class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
                    <template x-if="field.type === 'badges' && Array.isArray(field.values) && field.values.length > 0">
                        <span class="flex flex-wrap gap-1">
                            <template x-for="(badge, badgeIdx) in field.values" :key="badgeIdx">
                                <span class="chat-chip" x-text="badge"></span>
                            </template>
                        </span>
                    </template>

                    <template x-if="field.type === 'steps' && Array.isArray(field.values)">
                        @include('chat::livewire.chat.partials._step-list', ['steps' => 'field.values'])
                    </template>

                    <template x-if="field.type === 'boolean'">
                        <span class="chat-chip" x-text="field.new ?? field.value"></span>
                    </template>

                    {{-- min-w-0 lets a long URL ellipsize instead of widening the card on a phone. --}}
                    <template x-if="field.type === 'link'">
                        <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
                            <template x-for="(url, urlIdx) in (Array.isArray(field.values) && field.values.length > 0 ? field.values : [field.new ?? field.value].filter(Boolean))" :key="urlIdx">
                                <a
                                    :href="(String(url).startsWith('http') ? '' : 'https://') + url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="min-w-0 truncate text-primary-600 hover:underline dark:text-primary-400"
                                    x-text="url"
                                ></a>
                            </template>
                        </span>
                    </template>

                    <template x-if="field.icon">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="size-4 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" :d="field.icon"></path>
                        </svg>
                    </template>

                    <template x-if="!['badges', 'boolean', 'link', 'steps'].includes(field.type)">
                        <span
                            class="min-w-0 break-words"
                            :class="String(field.new ?? field.value ?? '').includes('\n') ? 'whitespace-pre-wrap' : ''"
                            x-text="Array.isArray(field.values) && field.values.length > 0 ? field.values.join(', ') : (field.new ?? field.value)"
                        ></span>
                    </template>
                </span>
            </span>
        </span>
    </span>
</div>

{{-- One wrapped row of an opened receipt's values, drawn like the pending card's _dock-line-values.

     Expects $fields (an Alpine expression for the rows), $excluded (an expression for the left-out codes) and
     optionally $muted (values under a record's name). Needs `action` in the Alpine scope. --}}
@php
    $valueTone = ($muted ?? false) ? 'text-gray-600 dark:text-gray-300' : 'text-gray-900 dark:text-white';
    $leftOutLabel = \Relaticle\Chat\Enums\ProposalOutcome::LeftOut->label();
@endphp
<div x-data="{ get rows() { return {{ $fields }}; } }">
    <template x-if="rows.some((field) => !isLongValue(field))">
        <div class="overflow-hidden">
            <div class="-ms-4 flex flex-wrap items-baseline gap-y-0.5">
                <template x-for="(field, fieldIdx) in rows.filter((row) => !isLongValue(row))" :key="fieldIdx">
                    <span
                        class="relative inline-flex min-w-0 max-w-full items-baseline gap-1.5 ps-4 before:absolute before:start-1.5 before:text-gray-300 before:content-['·'] dark:before:text-gray-600"
                        data-proposal-field-row
                        :data-left-out="isExcluded({{ $excluded }}, field) ? 'true' : 'false'"
                        :title="showsFieldLabel(field, action, {{ $item ?? 'null' }}) ? null : field.label"
                    >
                        <template x-if="!field.icon && window.ATTRIBUTE_ICONS?.[field.attribute_icon]">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="size-3.5 shrink-0 self-center text-gray-400 dark:text-gray-500" aria-hidden="true" data-attribute-icon>
                                <path stroke-linecap="round" stroke-linejoin="round" :d="window.ATTRIBUTE_ICONS[field.attribute_icon]"></path>
                            </svg>
                        </template>

                        <template x-if="field.icon">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="size-3.5 shrink-0 self-center text-gray-400 dark:text-gray-500" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" :d="field.icon"></path>
                            </svg>
                        </template>

                        <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400" :class="showsFieldLabel(field, action, {{ $item ?? 'null' }}) ? '' : 'sr-only'" x-text="field.label"></span>

                        <span
                            class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5 text-sm {{ $valueTone }}"
                            :class="isExcluded({{ $excluded }}, field) ? 'opacity-60' : ''"
                        >
                            <template x-if="oldValue(field, action)">
                                <span :class="field.type === 'badges' ? 'chat-chip chat-chip-old' : 'chat-value-old'" x-text="oldValue(field, action)"></span>
                            </template>

                            <template x-if="oldValue(field, action) && fieldValues(field, action).length > 0">
                                <x-lucide-arrow-right class="chat-value-arrow" aria-hidden="true" />
                            </template>

                            <template x-if="['badges', 'boolean'].includes(field.type)">
                                <span class="flex flex-wrap gap-1">
                                    <template x-for="(chip, chipIdx) in fieldValues(field, action)" :key="chipIdx">
                                        <span class="chat-chip" x-text="chip"></span>
                                    </template>
                                </span>
                            </template>

                            <template x-if="field.type === 'link'">
                                <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
                                    <template x-for="(url, urlIdx) in fieldValues(field, action)" :key="urlIdx">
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

                            <template x-if="!['badges', 'boolean', 'link'].includes(field.type) && fieldValues(field, action).length > 0">
                                <span class="min-w-0 break-words" x-text="fieldValues(field, action).join(', ')"></span>
                            </template>
                        </span>

                        <template x-if="isExcluded({{ $excluded }}, field)">
                            <span class="shrink-0 text-xs text-gray-500 dark:text-gray-400">{{ $leftOutLabel }}</span>
                        </template>
                    </span>
                </template>
            </div>
        </div>
    </template>

    <template x-for="(field, fieldIdx) in rows.filter((row) => isLongValue(row))" :key="fieldIdx">
        <div class="mt-1 min-w-0" data-proposal-field-row :data-left-out="isExcluded({{ $excluded }}, field) ? 'true' : 'false'">
            <p class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                <template x-if="window.ATTRIBUTE_ICONS?.[field.attribute_icon]">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="size-3.5 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true" data-attribute-icon>
                        <path stroke-linecap="round" stroke-linejoin="round" :d="window.ATTRIBUTE_ICONS[field.attribute_icon]"></path>
                    </svg>
                </template>
                <span x-text="field.label"></span>
                <template x-if="isExcluded({{ $excluded }}, field)">
                    <span>{{ $leftOutLabel }}</span>
                </template>
            </p>

            <span class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5" :class="isExcluded({{ $excluded }}, field) ? 'opacity-60' : ''">
                <template x-if="oldValue(field, action)">
                    <span class="chat-value-old" x-text="oldValue(field, action)"></span>
                </template>

                <template x-if="oldValue(field, action)">
                    <x-lucide-arrow-right class="chat-value-arrow" aria-hidden="true" />
                </template>

                <span class="min-w-0" x-data="{ open: false, overflows: false }">
                    <span
                        class="line-clamp-2 whitespace-pre-wrap break-words text-sm {{ $valueTone }}"
                        :class="open && '!line-clamp-none'"
                        x-resize="overflows = $el.scrollHeight > $el.clientHeight + 1"
                        x-text="fieldValues(field, action).join(', ')"
                    ></span>
                    <button
                        type="button"
                        x-show="overflows || open"
                        x-cloak
                        x-on:click="open = ! open"
                        :aria-expanded="open"
                        class="chat-link text-xs text-primary-600 dark:text-primary-400"
                    >
                        <span x-show="! open">{{ __('more') }}</span>
                        <span x-show="open" x-cloak>{{ __('less') }}</span>
                    </button>
                </span>
            </span>
        </div>
    </template>
</div>

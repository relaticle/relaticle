{{-- The value half of one display row, shared by the single-record field grid and the plan line pairs.

     Expects: $row (from ProposalDockValues::row()), and optionally $clampable (long text gets two lines and "more") and $muted
     for a value that sits under its record's name.
     The arrow and the new value wrap as one, so a change too wide for its row puts "-> new" under the old value. --}}
@php
    $valueTone = ($muted ?? false) ? 'text-gray-600 dark:text-gray-300' : 'text-gray-900 dark:text-white';
    $type = $row['type'] ?? null;
    ['before' => $before, 'text' => $text, 'values' => $values] = $row;
@endphp
@if ($before !== null || $text !== null || $values !== [])
    <span class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
        @if ($before !== null)
            <span @class(['chat-chip chat-chip-old' => $type === 'badges', 'chat-value-old' => $type !== 'badges'])>{{ $before }}</span>
        @endif

        <span class="flex min-w-0 max-w-full items-center gap-x-1.5">
            @if ($before !== null && ($text !== null || $values !== []))
                <x-lucide-arrow-right class="chat-value-arrow" aria-hidden="true" />
            @endif

            <span class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
                @if ($values !== [])
                    @if ($type === 'link')
                        <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
                            @foreach ($values as $url)
                                <a
                                    href="{{ (str_starts_with($url, 'http') ? '' : 'https://').$url }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="min-w-0 truncate text-primary-600 hover:underline dark:text-primary-400"
                                >{{ $url }}</a>
                            @endforeach
                        </span>
                    @elseif ($type === 'badges')
                        @foreach ($values as $badge)
                            <span class="chat-chip">{{ $badge }}</span>
                        @endforeach
                    @else
                        <span class="min-w-0 break-words text-sm {{ $valueTone }}">{{ implode(', ', $values) }}</span>
                    @endif
                @elseif ($type === 'boolean' && $text !== null)
                    <span class="chat-chip">{{ $text }}</span>
                @elseif ($text !== null)
                    @if (is_string($row['icon'] ?? null) && $row['icon'] !== '')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="size-4 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $row['icon'] }}"></path>
                        </svg>
                    @endif

                    @if ($row['isLong'] && ($clampable ?? false))
                        <span
                            class="min-w-0"
                            x-data="{ open: false, overflows: false }"
                            x-init="$nextTick(() => overflows = $refs.text.scrollHeight > $refs.text.clientHeight + 1)"
                        >
                            <span
                                x-ref="text"
                                class="line-clamp-2 whitespace-pre-wrap break-words text-sm {{ $valueTone }}"
                                x-bind:class="open && '!line-clamp-none'"
                            >{{ $text }}</span>
                            <button
                                type="button"
                                x-show="overflows || open"
                                x-cloak
                                x-on:click="open = ! open"
                                x-bind:aria-expanded="open"
                                class="chat-link text-xs text-primary-600 dark:text-primary-400"
                            >
                                <span x-show="! open">{{ __('more') }}</span>
                                <span x-show="open" x-cloak>{{ __('less') }}</span>
                            </button>
                        </span>
                    @else
                        @foreach ($row['parts'] as $part)
                            @if ($part['isNew'])
                                <span class="chat-chip chat-chip-new" data-proposal-ref>
                                    <span class="truncate">{{ $part['text'] }}</span>
                                    <span class="font-normal opacity-75" aria-hidden="true">&middot;</span>
                                    <span class="font-normal opacity-80">{{ __('new') }}</span>
                                </span>
                            @else
                                <span @class([
                                    'min-w-0 break-words text-sm',
                                    $valueTone,
                                    'whitespace-pre-wrap' => str_contains($part['text'], "\n"),
                                ])>{{ $part['text'] }}</span>
                            @endif
                        @endforeach
                    @endif
                @endif
            </span>
        </span>
    </span>
@endif

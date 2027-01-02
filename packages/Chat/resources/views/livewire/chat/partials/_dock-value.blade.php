{{-- The value half of one display row, shared by the single-record field grid and the plan line pairs.

     Expects: $row, $clampable (long text gets two lines, or three when it has paragraphs, and "more"), $refLinks (the plan steps this value links to, drawn as "new" chips),
     and $muted for a value that sits under its record's name.
     The arrow and the new value wrap as one, so a change too wide for its row puts "-> new" under the old value. --}}
@php
    $clampable = $clampable ?? false;
    $refLinks = $refLinks ?? [];
    $valueTone = ($muted ?? false) ? 'text-gray-600 dark:text-gray-300' : 'text-gray-900 dark:text-white';
    $newValue = $row['new'] ?? $row['value'] ?? null;
    $oldValue = $row['old'] ?? null;
    $hasOld = ! in_array($oldValue, [null, ''], true);
    $hasNew = ! in_array($newValue, [null, ''], true);
    $values = is_array($row['values'] ?? null) ? $row['values'] : [];
    $type = $row['type'] ?? null;
    $isPlainText = $values === [] && ! in_array($type, ['boolean', 'link', 'badges'], true);
    $isText = static fn (mixed $value): bool => mb_strlen((string) $value) > 48 || str_contains((string) $value, "\n");
    $isLong = $clampable && $isPlainText && $hasNew && ($isText($newValue) || ($hasOld && $refLinks === [] && $isText($oldValue)));
    $isRewrite = $isLong && $hasOld;
    $clampOf = static fn (mixed $value): string => str_contains((string) $value, "\n") ? 'line-clamp-3' : 'line-clamp-2';
    $paragraphs = static fn (mixed $value): array => preg_split('/\n{2,}/', (string) $value) ?: [];
    $oldIsChip = $type === 'badges';
@endphp
@if ($hasOld || $hasNew || $values !== [])
    <span
        class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5"
        @if ($isLong)
            x-data="{ open: false, overflows: false }"
            x-init="$nextTick(() => overflows = [...$el.querySelectorAll('[data-clamped]')].some((text) => text.scrollHeight > text.clientHeight + 1))"
        @endif
    >
        @if ($isRewrite)
            <span data-clamped class="chat-value-old {{ $clampOf($oldValue) }} break-words" x-bind:class="open && '!line-clamp-none'">@foreach ($paragraphs($oldValue) as $paragraph)<span class="chat-paragraph">{{ $paragraph }}</span>@endforeach</span>
        @elseif ($hasOld)
            <span @class(['chat-chip chat-chip-old' => $oldIsChip, 'chat-value-old' => ! $oldIsChip])>{{ $oldValue }}</span>
        @endif

        <span class="flex min-w-0 max-w-full {{ $isRewrite ? 'items-start [&>.chat-value-arrow]:mt-1' : 'items-center' }} gap-x-1.5">
            @if ($hasOld && ($hasNew || $values !== []))
                <x-lucide-arrow-right class="chat-value-arrow" aria-hidden="true" />
            @endif

            <span class="flex min-w-0 flex-wrap items-center gap-x-1.5 gap-y-0.5">
                @if ($values !== [])
                    @if ($type === 'link')
                        <span class="flex min-w-0 flex-wrap items-center gap-x-2 gap-y-0.5">
                            @foreach ($values as $url)
                                <a
                                    href="{{ (str_starts_with((string) $url, 'http') ? '' : 'https://').$url }}"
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
                    @elseif ($type === 'steps')
                        <ol class="chat-steps text-sm {{ $valueTone }}">
                            @foreach ($values as $step)
                                @php([$name, $details] = [...explode("\n", (string) $step, 2), null])
                                <li><span>{{ $name }}</span>@if ($details !== null)<small>{{ $details }}</small>@endif</li>
                            @endforeach
                        </ol>
                    @else
                        <span class="min-w-0 break-words text-sm {{ $valueTone }}">{{ implode(', ', $values) }}</span>
                    @endif
                @elseif ($type === 'boolean' && $hasNew)
                    <span class="chat-chip">{{ $newValue }}</span>
                @elseif ($hasNew)
                    @if (is_string($row['icon'] ?? null) && $row['icon'] !== '')
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="size-4 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $row['icon'] }}"></path>
                        </svg>
                    @endif

                    @if ($isLong)
                        <span class="min-w-0">
                            <span
                                data-clamped
                                class="{{ $isRewrite ? 'line-clamp-6' : $clampOf($newValue) }} break-words text-sm {{ $valueTone }}"
                                x-bind:class="open && '!line-clamp-none'"
                            >@foreach ($paragraphs($newValue) as $paragraph)<span class="chat-paragraph">{{ $paragraph }}</span>@endforeach</span>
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
                        @php($parts = \Relaticle\Chat\Support\RecordNameResolver::chipParts((string) $newValue, $refLinks))
                        @foreach ($parts as $part)
                            @if ($part['isNew'])
                                <span class="chat-chip chat-chip-new" data-proposal-ref>
                                    <span class="truncate">{{ $part['text'] }}</span>
                                    <span class="font-normal opacity-75" aria-hidden="true">&middot;</span>
                                    <span class="font-normal opacity-80">{{ __('new') }}</span>
                                </span>
                            @elseif (str_contains($part['text'], "\n"))
                                <span class="min-w-0 break-words text-sm {{ $valueTone }}">@foreach ($paragraphs($part['text']) as $paragraph)<span class="chat-paragraph">{{ $paragraph }}</span>@endforeach</span>
                            @else
                                <span class="min-w-0 break-words text-sm {{ $valueTone }}">{{ $part['text'] }}</span>
                            @endif
                        @endforeach
                    @endif
                @endif
            </span>
        </span>
    </span>
@endif

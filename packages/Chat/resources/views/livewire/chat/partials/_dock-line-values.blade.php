{{-- The values of one plan line or batch row, as compact `label value` pairs.

     Expects: $line (from ProposalDockValues::line()), $stepId, and $index (the batch row, or null for a whole step).

     Short values flow on one wrapped row. Long text gets its own row, clamped to two lines with "more". --}}
@php
    $editCall = fn (array $row): string => 'editField('.collect([$row['code'], $stepId, $index ?? null])->whereNotNull()->map(fn (string|int $part): string => (string) \Illuminate\Support\Js::from($part))->implode(', ').')';
@endphp

@if ($line['pairs'] !== [])
    {{-- Each pair draws its separator before itself; the clip hides the one on a pair that starts a line.
         The edit button lies over the pair's icon: one that takes room pushes the value away from the mouse. --}}
    <div class="overflow-hidden">
        <div class="-ms-4 flex flex-wrap items-baseline gap-y-1">
            @foreach ($line['pairs'] as $row)
                <span
                    class="group/pair relative inline-flex min-w-0 max-w-full items-baseline gap-1.5 ps-4 before:absolute before:start-1.5 before:text-gray-300 before:content-['·'] dark:before:text-gray-600"
                    data-proposal-field-row
                    @if ($row['hidesLabel']) title="{{ $row['label'] ?? '' }}" @endif
                >
                    @if ($row['glyph'] !== null)
                        <x-chat::attribute-icon :name="$row[\Relaticle\Chat\Support\AttributeIcon::KEY]" class="size-3.5 shrink-0 self-center text-gray-400 dark:text-gray-500" />
                    @endif
                    <span @class(['shrink-0 text-xs text-gray-500 dark:text-gray-400', 'sr-only' => $row['hidesLabel']])>{{ $row['label'] ?? '' }}</span>
                    @include('chat::livewire.chat.partials._dock-value', ['row' => $row, 'muted' => true])
                    @if ($row['canEdit'])
                        <button
                            type="button"
                            wire:click="{{ $editCall($row) }}"
                            @class([
                                'chat-icon-button size-5 self-center pointer-coarse:size-8 pointer-fine:sm:absolute pointer-fine:sm:top-1/2 pointer-fine:sm:-translate-y-1/2 pointer-fine:sm:bg-(--surface-elevated-bg) pointer-fine:sm:opacity-0 pointer-fine:sm:group-hover/pair:opacity-100 pointer-fine:sm:focus-visible:opacity-100',
                                'pointer-fine:sm:start-[0.8125rem]' => $row['glyph'] !== null,
                                'pointer-fine:sm:end-0' => $row['glyph'] === null,
                            ])
                            aria-label="{{ __('Edit :field', ['field' => $row['label'] ?? '']) }}"
                        >
                            <x-lucide-square-pen class="h-3 w-3 shrink-0" aria-hidden="true" />
                        </button>
                    @endif
                </span>
            @endforeach
        </div>
    </div>
@endif

@foreach ($line['long'] as $row)
    <div class="group/pair mt-1 flex min-w-0 items-start gap-1.5" data-proposal-field-row>
        <div class="min-w-0 flex-1">
            <p class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                <x-chat::attribute-icon :name="$row[\Relaticle\Chat\Support\AttributeIcon::KEY] ?? null" class="size-3.5 shrink-0 text-gray-400 dark:text-gray-500" />
                {{ $row['label'] ?? '' }}
            </p>
            @include('chat::livewire.chat.partials._dock-value', ['row' => $row, 'clampable' => true, 'muted' => true])
        </div>
        @if ($row['canEdit'])
            <button
                type="button"
                wire:click="{{ $editCall($row) }}"
                class="chat-icon-button pointer-fine:size-5 focus-visible:opacity-100 pointer-fine:sm:opacity-0 pointer-fine:sm:group-hover/pair:opacity-100"
                aria-label="{{ __('Edit :field', ['field' => $row['label'] ?? '']) }}"
            >
                <x-lucide-square-pen class="h-3 w-3" aria-hidden="true" />
            </button>
        @endif
    </div>
@endforeach

@if ($line['editing'])
    <div class="mt-1" data-proposal-field-row>
        @include('chat::livewire.chat.partials._dock-field', ['row' => [...$line['editing'], 'isOpen' => true], 'stepId' => $stepId])
    </div>
@endif

{{-- The values of one plan line or batch row, as compact `label value` pairs.

     Expects: $fields (display rows), $stepId, $titleKey / $titleLabels (the identity row the line header already shows), $editableCodes,
     $index (the batch row, or null for a whole step), $skipTitle, $refLinks, and optionally $compact (a create, where an icon
     unique among the pairs stands in for its label), $otherIconCounts (icons the card shows beside these pairs) and $muted
     (values under a record's name).

     Short values flow on one wrapped row. Text over 48 characters gets its own row, clamped to two lines with "more". --}}
@php
    $index ??= null;
    $skipTitle ??= true;
    $editableCodes ??= [];
    $refLinks ??= [];
    $compact ??= false;
    $muted ??= false;
    $otherIconCounts ??= [];
    $pairs = [];
    $longRows = [];
    $editingRows = [];

    foreach ($fields as $row) {
        $code = $row['code'] ?? null;

        if ($skipTitle && ($code === null ? in_array($row['label'] ?? null, $titleLabels, true) : $code === $titleKey)) {
            continue;
        }

        $newValue = $row['new'] ?? $row['value'] ?? null;
        $oldValue = $row['old'] ?? null;
        $values = array_values(array_filter(is_array($row['values'] ?? null) ? $row['values'] : [], fn (mixed $value): bool => is_scalar($value) && trim((string) $value) !== ''));

        if (trim((string) (is_scalar($newValue) ? $newValue : '')) === '' && trim((string) (is_scalar($oldValue) ? $oldValue : '')) === '' && $values === []) {
            continue;
        }

        $isEditing = $code !== null
            && in_array($code, $editableCodes, true)
            && $editingFieldCode === $code
            && $editingStepId === $stepId
            && ($index === null || $cursor === $index);
        $isLong = $values === []
            && ! in_array($row['type'] ?? null, ['boolean', 'link', 'badges'], true)
            && ! in_array($newValue, [null, ''], true)
            && (mb_strlen((string) $newValue) > 48 || str_contains((string) $newValue, "\n"));

        if ($isEditing) {
            $editingRows[] = $row;
        } elseif ($isLong) {
            $longRows[] = $row;
        } else {
            $pairs[] = $row;
        }
    }

    $editFor = fn (array $row): bool => ($row['code'] ?? null) !== null && in_array($row['code'], $editableCodes, true);
    $editCall = fn (array $row): string => $index === null
        ? 'editField('.\Illuminate\Support\Js::from($row['code']).', '.\Illuminate\Support\Js::from($stepId).')'
        : 'editField('.\Illuminate\Support\Js::from($row['code']).', '.\Illuminate\Support\Js::from($stepId).', '.$index.')';
    $iconCounts = array_count_values(array_filter(array_map(static fn (array $row): ?string => is_string($row[\Relaticle\Chat\Support\AttributeIcon::KEY] ?? null) ? $row[\Relaticle\Chat\Support\AttributeIcon::KEY] : null, $pairs)));

    foreach ($otherIconCounts as $icon => $count) {
        $iconCounts[$icon] = ($iconCounts[$icon] ?? 0) + $count;
    }
@endphp

@if ($pairs !== [])
    {{-- Each pair draws its separator before itself; the clip hides the one on a pair that starts a line. --}}
    <div class="overflow-hidden">
        <div class="-ms-4 flex flex-wrap items-baseline gap-y-1">
            @foreach ($pairs as $row)
                @php
                    $hasInlineIcon = is_string($row['icon'] ?? null) && $row['icon'] !== '';
                    $attributeIcon = $hasInlineIcon
                        ? null
                        : \Relaticle\Chat\Support\AttributeIcon::path((string) ($row[\Relaticle\Chat\Support\AttributeIcon::KEY] ?? ''));
                    $hidesLabel = $hasInlineIcon
                        || ($attributeIcon !== null && $compact && ! ($row[\Relaticle\Chat\Support\AttributeIcon::KEEPS_LABEL] ?? false) && ($iconCounts[$row[\Relaticle\Chat\Support\AttributeIcon::KEY]] ?? 0) === 1);
                @endphp
                <span
                    class="group/pair relative inline-flex min-w-0 max-w-full items-baseline gap-1.5 ps-4 before:absolute before:start-1.5 before:text-gray-300 before:content-['·'] dark:before:text-gray-600"
                    data-proposal-field-row
                    @if ($hidesLabel) title="{{ $row['label'] ?? '' }}" @endif
                >
                    @if ($attributeIcon !== null)
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="size-3.5 shrink-0 self-center text-gray-400 dark:text-gray-500" aria-hidden="true" data-attribute-icon>
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $attributeIcon }}"></path>
                        </svg>
                    @endif
                    <span @class(['shrink-0 text-xs text-gray-500 dark:text-gray-400', 'sr-only' => $hidesLabel])>{{ $row['label'] ?? '' }}</span>
                    @include('chat::livewire.chat.partials._dock-value', ['row' => $row, 'clampable' => false, 'refLinks' => $refLinks, 'muted' => $muted])
                    @if ($editFor($row))
                        <button
                            type="button"
                            wire:click="{{ $editCall($row) }}"
                            class="chat-icon-button size-5 self-center pointer-coarse:size-8 pointer-fine:sm:-ms-1.5 pointer-fine:sm:w-0 pointer-fine:sm:overflow-hidden pointer-fine:sm:opacity-0 pointer-fine:sm:group-hover/pair:ms-0 pointer-fine:sm:group-hover/pair:w-5 pointer-fine:sm:group-hover/pair:opacity-100 pointer-fine:sm:focus-visible:ms-0 pointer-fine:sm:focus-visible:w-5 pointer-fine:sm:focus-visible:opacity-100"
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

@foreach ($longRows as $row)
    <div class="group/pair mt-1 flex min-w-0 items-start gap-1.5" data-proposal-field-row>
        <div class="min-w-0 flex-1">
            @php($longIcon = \Relaticle\Chat\Support\AttributeIcon::path((string) ($row[\Relaticle\Chat\Support\AttributeIcon::KEY] ?? '')))
            <p class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                @if ($longIcon !== null)
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="size-3.5 shrink-0 text-gray-400 dark:text-gray-500" aria-hidden="true" data-attribute-icon>
                        <path stroke-linecap="round" stroke-linejoin="round" d="{{ $longIcon }}"></path>
                    </svg>
                @endif
                {{ $row['label'] ?? '' }}
            </p>
            @include('chat::livewire.chat.partials._dock-value', ['row' => $row, 'clampable' => true, 'refLinks' => $refLinks, 'muted' => $muted])
        </div>
        @if ($editFor($row))
            <button
                type="button"
                wire:click="{{ $editCall($row) }}"
                class="chat-icon-button size-5 pointer-coarse:size-8 focus-visible:opacity-100 pointer-fine:sm:opacity-0 pointer-fine:sm:group-hover/pair:opacity-100"
                aria-label="{{ __('Edit :field', ['field' => $row['label'] ?? '']) }}"
            >
                <x-lucide-square-pen class="h-3 w-3" aria-hidden="true" />
            </button>
        @endif
    </div>
@endforeach

@foreach ($editingRows as $row)
    <div class="mt-1" data-proposal-field-row>
        @include('chat::livewire.chat.partials._dock-field', [
            'row' => $row,
            'stepId' => $stepId,
            'isEditable' => true,
            'isEditing' => true,
            'isExcludable' => false,
            'isExcluded' => false,
            'refLinks' => $refLinks,
        ])
    </div>
@endforeach

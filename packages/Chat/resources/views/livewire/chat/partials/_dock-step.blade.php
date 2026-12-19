{{-- One line of the docked change list (or the whole card, when there is one proposal).

     Expects: $step (the view model from ProposalCard::stepViews()), $isPlan.

     Every record the footer will approve is on screen with its own x, so Approve
     never writes anything the user was not shown. --}}
@php
    $stepId = $step['id'];
    $entityIcon = \Relaticle\Chat\Support\RecordChipRenderer::iconPath($step['recordType']);
    $isDelete = $step['operation'] === 'delete';
    $verb = match ($step['operation']) {
        'update' => __('Update'),
        'delete' => __('Delete'),
        default => $step['createLabel'],
    };
    $lineName = $step['isBatch'] || $step['recordLabel'] === '' ? $step['summary'] : $step['recordLabel'];
    $showVerb = ! $step['isBatch'] && $step['recordLabel'] !== '';

    $isLeftOut = in_array($stepId, $leftOutStepIds, true);
    $takenRoots = $takenBy[$stepId] ?? [];
    $isTaken = $takenRoots !== [];
    $isOut = $isLeftOut || $isTaken;
    $describeStep = function (?array $other): array {
        $count = $other === null ? 1 : ($other['isBatch'] ? count($other['items']) : 1);
        $name = match (true) {
            $other === null => '',
            $other['isBatch'] => $count > 1 ? '' : ($other['items'][0]['label'] ?? $other['summary']),
            default => $other['recordLabel'] !== '' ? $other['recordLabel'] : $other['summary'],
        };

        return ['name' => $name, 'count' => $count, 'entities' => $other === null ? '' : \Relaticle\Chat\Enums\ProposalEntity::from($other['entity_type'])->plural($count)];
    };
    $joinNames = fn (array $ids): string => \Illuminate\Support\Arr::join(
        array_map(function (string $id) use ($steps, $describeStep): string {
            $described = $describeStep(collect($steps)->firstWhere('id', $id));

            return $described['name'] !== '' ? $described['name'] : "{$described['count']} {$described['entities']}";
        }, $ids),
        ', ',
        ' '.__('and').' ',
    );
    $linkedId = $takenVia[$stepId] ?? ($takenRoots[0] ?? null);
    $linked = $describeStep($linkedId !== null ? collect($steps)->firstWhere('id', $linkedId) : null);
    $linkedIsLeftOut = in_array($linkedId, $leftOutStepIds, true);
    $linkedRoots = $linkedIsLeftOut ? [] : ($takenBy[$linkedId] ?? []);
    $kept = $describeStep(count($takenRoots) === 1 ? collect($steps)->firstWhere('id', $takenRoots[0]) : null);
    $leftOutRowsHere = $leftOutRowIndexes[$stepId] ?? [];

    $skipTitle = $step['operation'] !== 'update';
    // The header or the row label already names the record; an uneditable row saying it again is noise.
    $repeatsName = static fn (array $row, string $name): bool => ! isset($row['code']) && $name !== '' && ($row['value'] ?? null) === $name;
    $singleRows = array_values(array_filter($step['fields'], static fn (array $row): bool => ! $repeatsName($row, $step['recordLabel'])));
    // A value every record of the batch shares, before and after, is said once under the header.
    $sharedRows = [];

    if (in_array($step['operation'], ['create', 'update'], true) && count($step['items']) > 1) {
        $shownAs = static fn (array $field): string => json_encode([$field['old'] ?? null, $field['new'] ?? $field['value'] ?? null, $field['values'] ?? null], JSON_THROW_ON_ERROR);

        foreach ($step['items'][0]['fields'] as $candidate) {
            $label = $candidate['label'] ?? '';

            if ($label === '' || isset($candidate['group']) || $repeatsName($candidate, $step['items'][0]['label'])) {
                continue;
            }

            $sharedEverywhere = collect($step['items'])->every(
                fn (array $item): bool => collect($item['fields'])->contains(fn (array $field): bool => ($field['label'] ?? null) === $label && $shownAs($field) === $shownAs($candidate))
            );

            if ($sharedEverywhere) {
                $sharedRows[$label] = $candidate;
            }
        }
    }

    $sharedChange = [];

    if ($step['operation'] === 'update' && count($step['items']) > 1) {
        foreach ($step['items'][0]['fields'] as $candidate) {
            $label = $candidate['label'] ?? '';
            $new = $candidate['new'] ?? null;

            if ($label === '' || isset($sharedRows[$label]) || in_array($new, [null, ''], true)) {
                continue;
            }

            $sharedEverywhere = collect($step['items'])->every(
                fn (array $item): bool => collect($item['fields'])->contains(fn (array $field): bool => ($field['label'] ?? null) === $label && ($field['new'] ?? null) === $new)
            );

            if ($sharedEverywhere) {
                $sharedChange[$label] = $new;
            }
        }
    }

    $groupOf = fn (array $item): string => (string) (collect($item['fields'])->first(fn (array $field): bool => isset($field['group']))['group'] ?? '');
    $itemGroups = $step['isBatch'] ? collect($step['items'])->groupBy($groupOf)->all() : [];
    $showsGroups = array_keys($itemGroups) !== [''] && $itemGroups !== [];

    $excludableCodes = $isPlan ? [] : ($step['excludableCodes'] ?? []);
    $holdsOwnApproval = $step['needsOwnApproval'];
@endphp

@if ($isPlan && $holdsOwnApproval)
    @include('chat::livewire.chat.partials._dock-own-line', ['step' => $step])
@else
    <div class="group/line" wire:key="step-{{ $stepId }}">
        <div class="flex items-start gap-2.5 px-4 pb-1.5 pt-3">
            <span
                class="flex min-w-0 flex-1 items-start gap-2.5"
                @if ($entityIcon && $lineName !== '') data-proposal-record-chip data-record-type="{{ $step['recordType'] }}" @endif
            >
                @if ($entityIcon)
                    <span
                        @class([
                            'mt-px flex h-6 w-6 shrink-0 items-center justify-center rounded-md',
                            'bg-red-50 text-red-600 dark:bg-red-400/10 dark:text-red-400' => $step['deletes'],
                            'bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400' => ! $step['deletes'],
                        ])
                        aria-hidden="true"
                    >
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" class="h-3.5 w-3.5" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="{{ $entityIcon }}" />
                        </svg>
                    </span>
                @endif

                <span class="min-w-0 flex-1">
                    <span @class([
                        'block truncate text-sm leading-6',
                        'text-gray-400 line-through dark:text-gray-500' => $isOut,
                    ])>
                        @if ($showVerb)
                            <span @class(['text-gray-500 dark:text-gray-400' => ! $isOut])>{{ $verb }}</span>
                        @endif
                        <span @class(['font-semibold', 'text-gray-900 dark:text-white' => ! $isOut])>{{ $lineName }}</span>
                    </span>

                    @if ($sharedChange !== [] && ! $isOut)
                        <span class="block text-xs leading-5 text-gray-500 dark:text-gray-400">
                            @foreach ($sharedChange as $label => $new)
                                {{ __(':field to :value', ['field' => $label, 'value' => $new]) }}@unless ($loop->last) &middot; @endunless
                            @endforeach
                        </span>
                    @endif

                    @if ($sharedRows !== [] && ! $isOut)
                        <span class="block pt-0.5" data-proposal-shared-values>
                            @include('chat::livewire.chat.partials._dock-line-values', [
                                'fields' => array_values($sharedRows),
                                'stepId' => $stepId,
                                'titleKey' => $step['titleKey'],
                                'titleLabels' => $step['titleLabels'],
                                'editableCodes' => [],
                                'index' => null,
                                'skipTitle' => $skipTitle,
                                'refLinks' => $step['refLinks'],
                                'compact' => $step['operation'] === 'create',
                                'muted' => true,
                            ])
                        </span>
                    @endif
                </span>
            </span>

            @if ($holdsOwnApproval && ! $isPlan)
                <span class="mt-1 inline-flex shrink-0 items-center gap-1 text-xs text-gray-500 dark:text-gray-400">
                    <x-lucide-lock class="h-3 w-3" aria-hidden="true" />
                    {{ __('Own approval') }}
                </span>
            @endif

            @if ($isPlan && ! $holdsOwnApproval && ! $isTaken)
                <button
                    type="button"
                    wire:click="toggleLeftOut(@js($stepId))"
                    wire:loading.attr="disabled"
                    @disabled($editingFieldCode !== null)
                    @class([
                        'chat-icon-button size-8 [&>svg]:size-4' => ! $isLeftOut,
                        'chat-link inline-flex min-h-8 shrink-0 items-center px-1.5 text-xs text-primary-600 dark:text-primary-400' => $isLeftOut,
                    ])
                    aria-label="{{ $isLeftOut ? __('Keep :name', ['name' => $lineName]) : __('Leave out :name', ['name' => $lineName]) }}"
                >
                    @if ($isLeftOut)
                        {{ __('Keep') }}
                    @else
                        <x-lucide-x class="h-4 w-4" aria-hidden="true" />
                    @endif
                </button>
            @endif
        </div>

        @if ($isTaken)
            <p class="chat-notice chat-notice-warning mb-3 me-4 ms-[3.125rem] flex-wrap items-baseline gap-x-2" data-proposal-left-out-note>
                <span>{{ $linkedIsLeftOut
                    ? trans_choice(':name is left out, so this :entity is left out too. It links to :name.|These :count :entities are left out, so this :entity is left out too. It links to them.', $linked['count'], ['name' => $linked['name'], 'entity' => $step['entityNoun'], 'count' => $linked['count'], 'entities' => $linked['entities']])
                    : trans_choice(':name is left out with :roots, so this :entity is left out too. It links to :name.|These :count :entities are left out with :roots, so this :entity is left out too. It links to them.', $linked['count'], ['name' => $linked['name'], 'roots' => $joinNames($linkedRoots), 'entity' => $step['entityNoun'], 'count' => $linked['count'], 'entities' => $linked['entities']]) }}</span>
                <button
                    type="button"
                    wire:click="keepLeftOut(@js($takenRoots))"
                    wire:loading.attr="disabled"
                    class="chat-link"
                >{{ count($takenRoots) === 1
                    ? trans_choice('Keep :name|Keep these :count :entities', $kept['count'], ['name' => $kept['name'], 'count' => $kept['count'], 'entities' => $kept['entities']])
                    : __('Keep :names', ['names' => $joinNames($takenRoots)]) }}</button>
            </p>
        @endif

        @if (! $isOut)
            @foreach ($step['warnings'] as $warning)
                <p class="mb-2 me-4 ms-[3.125rem] flex items-start gap-1.5 text-xs leading-5 text-amber-700 dark:text-amber-400" data-proposal-warning>
                    <x-lucide-triangle-alert class="mt-0.5 h-3.5 w-3.5 shrink-0" aria-hidden="true" />
                    <span>{{ $warning }}</span>
                </p>
            @endforeach
        @endif

        @if (! $isOut && ! $step['isBatch'] && isset($step['overwriteNotices'][0]))
            @include('chat::livewire.chat.partials._dock-overwrite-notice', ['notice' => $step['overwriteNotices'][0], 'class' => 'mb-2 me-4 ms-[3.125rem]'])
        @endif

        @if (! $isOut && ! $step['isBatch'] && isset($step['repeatNotices'][0]))
            @include('chat::livewire.chat.partials._dock-overwrite-notice', ['notice' => $step['repeatNotices'][0]['text'], 'noticeUrl' => $step['repeatNotices'][0]['url'], 'noticeKind' => 'repeat', 'class' => 'mb-2 me-4 ms-[3.125rem]'])
        @endif

        @if (! $isOut)
            @if ($step['isBatch'])
                <div class="pb-2 pe-2 ps-[3.125rem]">
                    @foreach ($showsGroups ? $itemGroups : ['' => $step['items']] as $group => $groupItems)
                        @if ($group !== '')
                            <p class="pb-0.5 pt-1.5 text-xs font-medium text-gray-500 dark:text-gray-400" data-proposal-batch-group>
                                {{ $group }} <span class="font-normal text-gray-500 dark:text-gray-400">&middot; {{ count($groupItems) }}</span>
                            </p>
                        @endif

                        <div class="divide-y divide-gray-100 dark:divide-white/5">
                            @foreach ($groupItems as $item)
                                @php
                                    $rowIndex = $item['index'];
                                    $rowOut = in_array($rowIndex, $leftOutRowsHere, true);
                                    $linkedFrom = $linkedRows[$stepId][$rowIndex] ?? null;
                                    $rowFields = array_values(array_map(
                                        static fn (array $field): array => isset($sharedChange[$field['label'] ?? '']) ? array_diff_key($field, ['new' => true, 'values' => true]) : $field,
                                        array_filter($item['fields'], static fn (array $field): bool => ! isset($field['group']) && ! isset($sharedRows[$field['label'] ?? '']) && ! $repeatsName($field, $item['label'])),
                                    ));
                                    $showsValues = ! $rowOut && $rowFields !== [];
                                @endphp

                                <div class="group/row" wire:key="batch-item-{{ $stepId }}-{{ $rowIndex }}">
                                    <div class="flex min-h-8 items-start gap-x-3">
                                        <div class="flex min-w-0 flex-1 flex-col gap-0.5 py-1.5">
                                            <span
                                                data-proposal-batch-row
                                                @class([
                                                    'min-w-0 max-w-full truncate text-sm font-medium',
                                                    'text-gray-900 dark:text-white' => ! $rowOut,
                                                    'text-gray-400 line-through dark:text-gray-500' => $rowOut,
                                                ])
                                            >{{ $item['label'] }}</span>

                                            @if ($showsValues)
                                                <div class="min-w-0 max-w-full text-sm">
                                                    @include('chat::livewire.chat.partials._dock-line-values', [
                                                        'fields' => $rowFields,
                                                        'stepId' => $stepId,
                                                        'titleKey' => $step['titleKey'],
                                                        'titleLabels' => $step['titleLabels'],
                                                        'editableCodes' => $step['editableCodes'],
                                                        'index' => $rowIndex,
                                                        'skipTitle' => $skipTitle,
                                                        'refLinks' => $step['refLinks'],
                                                        'compact' => $step['operation'] === 'create',
                                                        'muted' => true,
                                                    ])
                                                </div>
                                            @endif
                                        </div>

                                        @if ($linkedFrom !== null)
                                            <span class="shrink-0 py-2 text-xs text-gray-500 dark:text-gray-400">{{ __('linked from :step', ['step' => $linkedFrom]) }}</span>
                                        @else
                                            <button
                                                type="button"
                                                wire:click="toggleLeftOutRow(@js($stepId), {{ $rowIndex }})"
                                                wire:loading.attr="disabled"
                                                @disabled($editingFieldCode !== null)
                                                @class([
                                                    'chat-icon-button size-8 [&>svg]:size-4' => ! $rowOut,
                                                    'chat-link inline-flex min-h-8 shrink-0 items-center px-1.5 text-xs text-primary-600 dark:text-primary-400' => $rowOut,
                                                ])
                                                aria-label="{{ $rowOut ? __('Keep :name', ['name' => $item['label']]) : __('Leave out :name', ['name' => $item['label']]) }}"
                                            >
                                                @if ($rowOut)
                                                    {{ __('Keep') }}
                                                @else
                                                    <x-lucide-x class="h-4 w-4" aria-hidden="true" />
                                                @endif
                                            </button>
                                        @endif
                                    </div>

                                    @if (! $rowOut && isset($step['overwriteNotices'][$rowIndex]))
                                        @include('chat::livewire.chat.partials._dock-overwrite-notice', ['notice' => $step['overwriteNotices'][$rowIndex], 'class' => 'my-1'])
                                    @endif

                                    @if (! $rowOut && isset($step['repeatNotices'][$rowIndex]))
                                        @include('chat::livewire.chat.partials._dock-overwrite-notice', ['notice' => $step['repeatNotices'][$rowIndex]['text'], 'noticeUrl' => $step['repeatNotices'][$rowIndex]['url'], 'noticeKind' => 'repeat', 'class' => 'my-1'])
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            @elseif ($isPlan)
                <div class="pb-2.5 pe-3 ps-[3.125rem] text-sm">
                    @include('chat::livewire.chat.partials._dock-line-values', [
                        'fields' => $isDelete ? array_values(array_filter($step['fields'], static fn (array $row): bool => ! $repeatsName($row, $lineName))) : $step['fields'],
                        'stepId' => $stepId,
                        'titleKey' => $step['titleKey'],
                        'titleLabels' => $step['titleLabels'],
                        'editableCodes' => $step['editableCodes'],
                        'index' => null,
                        'skipTitle' => $skipTitle,
                        'refLinks' => $step['refLinks'],
                        'compact' => $step['operation'] === 'create',
                        'muted' => true,
                    ])
                </div>
            @elseif ($singleRows !== [])
                <div class="pb-2 pe-2 ps-[3.125rem]">
                    @foreach ($singleRows as $row)
                        <div data-proposal-field-row>
                            @include('chat::livewire.chat.partials._dock-field', [
                                'row' => $row,
                                'stepId' => $stepId,
                                'isEditable' => ($row['code'] ?? null) !== null && in_array($row['code'], $step['editableCodes'], true),
                                'isEditing' => $editingFieldCode !== null && $editingFieldCode === ($row['code'] ?? null) && $editingStepId === $stepId,
                                'isExcludable' => ($row['code'] ?? null) !== null && in_array($row['code'], $excludableCodes, true),
                                'isExcluded' => ($row['code'] ?? null) !== null && in_array($row['code'], $excludedFields, true),
                                'clamp' => ! $holdsOwnApproval,
                                'refLinks' => $step['refLinks'],
                            ])
                        </div>
                    @endforeach
                </div>
            @endif
        @endif
    </div>
@endif

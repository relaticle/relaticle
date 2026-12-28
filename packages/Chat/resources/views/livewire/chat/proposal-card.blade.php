@php
    $operation = $proposal?->operation->value;
    $approvableSteps = array_filter($steps, fn (array $step): bool => ! $step['needsOwnApproval']);
    $ownApprovalCount = count($steps) - count($approvableSteps);
    $totalRecordCount = array_sum(array_map(fn (array $step): int => $step['isBatch'] ? count($step['items']) : 1, $approvableSteps));
    $countedSteps = array_filter($approvableSteps, fn (array $step): bool => ! in_array($step['id'], $leftOutStepIds, true) && ! isset($takenBy[$step['id']]));
    $hasDelete = array_filter($countedSteps, fn (array $step): bool => $step['deletes']) !== [];
    $isWebAccess = ! $isPlan && ($steps[0]['entity_type'] ?? null) === \Relaticle\Chat\Enums\ProposalEntity::WebAccess->value;
    $holdsOwnApproval = ! $isPlan && ($steps[0]['needsOwnApproval'] ?? false);
    $isStandaloneBatch = ! $isPlan && ($steps[0]['isBatch'] ?? false);
    $rowsIn = $isStandaloneBatch
        ? count($steps[0]['items']) - count(array_intersect(array_column($steps[0]['items'], 'index'), $leftOutRowIndexes[$steps[0]['id']] ?? []))
        : 0;
    $decisionCount = $holdsOwnApproval ? $rowsIn : $approvableRecordCount;

    if ($isPlan) {
        $loneStep = count($countedSteps) === 1 ? reset($countedSteps) : null;
        $primaryLabel = $hasOwnApprovalSteps && $loneStep !== null && ! $loneStep['isBatch']
            ? __('Approve :entity', ['entity' => $loneStep['entityNoun']])
            : trans_choice('Approve :count change|Approve :count changes', $approvableRecordCount, ['count' => $approvableRecordCount]);
        $showPrimary = $approvableRecordCount > 0;
        $discardLabel = __('Discard all');
    } else {
        $isBatchApproval = $isStandaloneBatch && ! $holdsOwnApproval && ! $steps[0]['deletes'];
        $primaryLabel = match (true) {
            $isBatchApproval => trans_choice('Approve :count change|Approve :count changes', $approvableRecordCount, ['count' => $approvableRecordCount]),
            $overwrites => __('Overwrite'),
            ! $isStandaloneBatch && isset($steps[0]['confirmLabel']) => $steps[0]['confirmLabel'],
            default => $proposal?->entity_type->confirmLabel($proposal->operation, max($decisionCount, 1)) ?? __('Approve'),
        };
        $showPrimary = ! $isStandaloneBatch || $decisionCount > 0;
        $discardLabel = $isBatchApproval ? __('Discard all') : ($proposal?->entity_type->declineLabel() ?? __('Discard'));
    }

    $primaryAction = $isPlan || ($isStandaloneBatch && ! $holdsOwnApproval) ? 'approveAll' : 'createCurrent';
    $discardAction = $isPlan ? 'discardAll' : 'discardCurrent';
    $isDestructive = $isPlan ? $hasDelete : ($steps[0]['deletes'] ?? false);
    $primaryIsSend = $holdsOwnApproval;
    $showsShortcut = ! $primaryIsRisky;

    // Every change of an update left out: approving would write nothing, so
    // the confirm is disabled rather than minting an "Approved" no-op.
    $allChangesExcluded = ! $isPlan
        && $operation === 'update'
        && ($steps[0]['excludableCodes'] ?? []) !== []
        && array_diff($steps[0]['excludableCodes'], $excludedFields) === [];
    $primaryBlocked = $editingFieldCode !== null || $allChangesExcluded;
    $primaryBlockedHint = $editingFieldCode !== null
        ? __('Finish editing the field first')
        : __('Every change is left out; there is nothing to approve');
@endphp

<div class="flex min-h-0 flex-col">
    @if ($proposal)
        {{-- The block surface the read results use, lifted by a small shadow: the primary button carries the decision. --}}
        {{-- fi-fixed-positioning-context makes a Select open its options with
             position: fixed, so the steps scroller below cannot clip them. --}}
        <div class="chat-block chat-block-elevated fi-fixed-positioning-context flex min-h-0 flex-col">
            @if ($isPlan)
                <div class="chat-block-header">
                    <span class="chat-block-icon" aria-hidden="true"><x-lucide-list-todo /></span>
                    <p class="chat-block-title flex-1 tabular-nums">
                        {{ $approvableRecordCount === $totalRecordCount
                            ? trans_choice(':count change|:count changes', $totalRecordCount, ['count' => $totalRecordCount])
                            : __(':count of :total changes', ['count' => $approvableRecordCount, 'total' => $totalRecordCount]) }}
                    </p>
                    @if ($ownApprovalCount > 0)
                        <span class="chat-block-meta inline-flex items-center gap-1 tabular-nums">
                            <x-lucide-lock class="size-3 shrink-0" aria-hidden="true" />
                            <span>+{{ $ownApprovalCount }} &middot; {{ __('Own approval') }}</span>
                        </span>
                    @endif
                </div>
            @endif

            @if ($isWebAccess)
                @include('chat::livewire.chat.partials._dock-web-access', ['step' => $steps[0], 'proposal' => $proposal])
            @else
            {{-- A plan can be taller than the dock: the lines scroll, so the
                 decision buttons never leave the viewport. --}}
            <div @class([
                'min-h-0 flex-1 overflow-y-auto overscroll-contain',
                'pb-2' => ! $isPlan || ! array_last($steps)['needsOwnApproval'],
                'divide-y divide-[var(--border-subtle)]' => $isPlan,
            ])>
                @foreach ($steps as $step)
                    @include('chat::livewire.chat.partials._dock-step', ['step' => $step, 'isPlan' => $isPlan])
                @endforeach
            </div>

            @error('resolve')
                <x-chat::notice tone="error" class="mx-4 mb-3" role="alert">
                    <span>{{ $message }}</span>
                </x-chat::notice>
            @enderror

            {{-- Footer: the decision. Separated by a hairline so it reads as one
                 deliberate step: a plain-text discard and a brand-colored confirm,
                 with the genuinely destructive delete in red. --}}
            <div class="chat-block-footer">
                <div class="ms-auto flex items-center gap-2">
                <button
                    type="button"
                    wire:key="discard-{{ $discardAction }}-{{ $steps[0]['id'] ?? '' }}"
                    wire:click="{{ $discardAction }}"
                    wire:loading.attr="disabled"
                    @if ($primaryIsSend)
                        x-data="{ armed: false }"
                        x-init="setTimeout(() => armed = true, 700)"
                        x-bind:disabled="{{ $editingFieldCode !== null ? 'true' : '! armed' }}"
                    @endif
                    @disabled($editingFieldCode !== null)
                    @if ($editingFieldCode !== null) title="{{ __('Finish editing the field first') }}" @endif
                    class="chat-button motion-safe:active:scale-[0.98]"
                >
                    {{ $discardLabel }}
                </button>

                @if ($showPrimary)
                <button
                    type="button"
                    wire:key="primary-{{ $primaryAction }}-{{ $steps[0]['id'] ?? '' }}"
                    wire:click="{{ $primaryAction }}"
                    wire:loading.attr="disabled"
                    @if ($showsShortcut) data-proposal-shortcut @endif
                    @if ($primaryIsSend)
                        x-data="{ armed: false }"
                        x-init="setTimeout(() => armed = true, 700)"
                        x-bind:disabled="{{ $primaryBlocked ? 'true' : '! armed' }}"
                    @endif
                    @disabled($primaryBlocked)
                    @if ($primaryBlocked) title="{{ $primaryBlockedHint }}" @endif
                    @class([
                        'chat-button shadow-xs motion-safe:active:scale-[0.98]',
                        'chat-button-danger' => $isDestructive,
                        'chat-button-primary' => ! $isDestructive,
                    ])
                >
                    <x-lucide-refresh-cw class="h-3 w-3 motion-safe:animate-spin" wire:loading wire:target="{{ $primaryAction }}" aria-hidden="true" />
                    <span>{{ $primaryLabel }}</span>
                    @if ($showsShortcut)
                    <kbd
                        x-data
                        x-text="/Mac|iP/.test(navigator.platform) ? '⌘⏎' : 'Ctrl+⏎'"
                        class="chat-kbd-on-primary"
                    ></kbd>
                    @endif
                </button>
                @endif
                </div>
            </div>
            @endif
        </div>
    @endif

    <x-filament-actions::modals />
</div>

{{-- Transcript receipt for one decided proposal group (a plan, or a plan of
     one). Expects the Alpine scope var `group`.

     Every step is one line, applied or not: the outcome's icon and verb, the
     record, what it set, and for a single step the time. A plan adds a head
     that says once what happened to all of it. Icons and words come from
     ProposalOutcome, so no colour carries meaning here. --}}
<div class="space-y-0.5" data-proposal-receipt :data-proposal-settled="receiptSettled(group) ? '' : null">
    <template x-if="receiptHead(group)">
        <div class="flex min-w-0 items-center gap-2">
            <p data-proposal-receipt-head class="chat-caption" x-text="receiptHead(group)"></p>

            <template x-if="canProposeAgain(group)">
                @include('chat::livewire.chat.partials._propose-again')
            </template>
        </div>
    </template>

    <template x-for="action in group.actions" :key="action.pending_action_id">
        <div>
            @include('chat::livewire.chat.partials._proposal-card-body')
        </div>
    </template>

    <template x-if="waitingNote(group)">
        <p class="chat-caption pt-0.5" data-proposal-waiting-note x-text="waitingNote(group)"></p>
    </template>
</div>

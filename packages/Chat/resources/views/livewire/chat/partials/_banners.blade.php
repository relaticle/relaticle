{{-- Send-throttle countdown: the message is kept and auto-sends --}}
<template x-if="rateLimit">
    <x-chat::notice :icon="false" class="mb-2 items-center justify-between gap-3 py-1 pe-1">
        {{-- The announcement is a static sr-only sentence: putting aria-live on
             the visible wrapper would re-announce the whole banner on every
             one-second tick of the countdown. --}}
        <span class="sr-only" role="status">{{ __('Sending too fast. Your message will send automatically.') }}</span>
        <span aria-hidden="true">
            {{-- Null-safe: this effect can re-evaluate during x-if
                 teardown; throwing here aborts Alpine's flush queue
                 and silently drops queued callbacks. --}}
            <span x-text="@js(__('Sending too fast. Sending again in :seconds.')).replace(':seconds', (rateLimit?.secondsLeft ?? 0) + 's')"></span>
            <template x-if="currentPlanLabel">
                <span class="text-amber-700/70 dark:text-amber-300/70" x-text="'· ' + @js(__(':plan plan')).replace(':plan', currentPlanLabel)"></span>
            </template>
        </span>
        <button
            type="button"
            x-on:click="clearRateLimit()"
            class="chat-button text-current hover:bg-amber-100 hover:text-current dark:text-current dark:hover:bg-amber-400/20"
        >
            {{ __('Cancel') }}
        </button>
    </x-chat::notice>
</template>

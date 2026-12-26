<template
    wire:key="table-load-failed"
    x-data="{
        failed: false,
        stopListening: null,
        init() {
            this.stopListening = $wire.$interceptAction('loadTable', ({ onFailure, onError }) => {
                onFailure(() => (this.failed = true))
                onError(() => (this.failed = true))
            })
        },
        destroy() {
            this.stopListening()
        },
        retry() {
            this.failed = false
            $wire.loadTable()
        },
    }"
    x-if="failed"
>
    <div class="fi-ta-empty-state fi-ta-load-failed" role="alert">
        <div class="fi-ta-empty-state-content">
            <div class="fi-ta-empty-state-icon-bg">
                <x-filament::icon icon="lucide-wifi-off" />
            </div>

            <h2 class="fi-ta-empty-state-heading">{{ __('filament/panel.tables.load_failed.heading') }}</h2>
            <p class="fi-ta-empty-state-description">{{ __('filament/panel.tables.load_failed.description') }}</p>

            <div class="fi-ta-actions fi-align-center">
                <x-filament::button color="gray" icon="lucide-rotate-cw" class="max-sm:min-h-11" x-on:click="retry()">
                    {{ __('filament/panel.tables.load_failed.retry') }}
                </x-filament::button>
            </div>
        </div>
    </div>
</template>

<x-filament-panels::page class="fi-edge-to-edge-page">
    @if ($edits)
        <livewire:sequences.editor :sequence-id="$sequenceId" :enrollment="$enrollment" :tab="$tab" />
    @elseif ($sequence)
        @include('sequences::components.reader')
    @endif
</x-filament-panels::page>

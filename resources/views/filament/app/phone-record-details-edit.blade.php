<div class="fi-sheet-footer">
    <x-filament::button
        class="w-full"
        x-on:click="close(); $wire.mountAction('edit', {}, {{ \Illuminate\Support\Js::from(['recordKey' => $this->getRecord()->getKey(), 'schemaComponent' => 'infolist.recordActions']) }})"
    >
        {{ __('filament/record-page.phone.edit') }}
    </x-filament::button>
</div>

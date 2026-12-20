// A table load still running when wire:navigate swaps the page would morph into the page left behind,
// whose Alpine scopes are gone, and throw. Livewire does not drop it yet (livewire/livewire#10857).
document.addEventListener('livewire:init', () => {
    let pendingLoads = new Set()

    window.Livewire.interceptAction(({ action, onFinish }) => {
        if (action.name !== 'loadTable') {
            return
        }

        pendingLoads.add(action)
        onFinish(() => pendingLoads.delete(action))
    })

    // Settled before the cancel: Filament calls loadTable from x-intersect, which leaves a rejection unhandled.
    document.addEventListener('livewire:navigating', () => {
        pendingLoads.forEach((action) => {
            action.resolvePromise()
            action.cancel()
        })
    })
})

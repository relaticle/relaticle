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

    // Livewire reads the body outside its own try: a cancel there would surface as an unhandled rejection,
    // and a dropped connection would leave the component waiting forever, refusing every later request.
    window.Livewire.interceptRequest(({ request, onResponse }) => {
        onResponse(({ response }) => {
            const readBody = response.text.bind(response)

            response.text = () =>
                readBody().catch((error) => {
                    if (!request.isCancelled()) {
                        request.invokeOnFailure({ error })
                        request.invokeOnFinish()

                        throw error
                    }

                    return ''
                })
        })
    })

    // Settled before the cancel: Filament calls loadTable from x-intersect, which leaves a rejection unhandled.
    document.addEventListener('livewire:navigating', () => {
        pendingLoads.forEach((action) => {
            action.resolvePromise()
            action.cancel()
        })
    })
})
